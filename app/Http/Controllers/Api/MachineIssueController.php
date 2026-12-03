<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMachineIssueRequest;
use App\Http\Requests\UpdateMachineIssueRequest;
use App\Http\Resources\MachineIssueResource;
use App\Models\Machine;
use App\Models\MachineIssue;
use App\Models\User;
use App\Notifications\MachineIssueReported;
use App\Services\CancellationService;
use App\Support\AnalyticsCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

/**
 * Machine issue reports. A report near a booking also excuses that booking
 * from a no-show strike (see CheckInService).
 */
class MachineIssueController extends Controller
{
    /**
     * POST /api/machines/{machine}/issues — set_maintenance=true also takes the
     * machine out of service and cancels its upcoming bookings (no strike).
     */
    public function store(StoreMachineIssueRequest $request, Machine $machine, CancellationService $cancellations): JsonResponse
    {
        $result = DB::transaction(function () use ($request, $machine, $cancellations) {
            $issue = MachineIssue::create([
                'machine_id' => $machine->id,
                'reported_by' => $request->user()->id,
                'description' => $request->validated('description'),
                'severity' => $request->validated('severity', 'medium'),
                'status' => 'open',
            ]);

            $cancelled = 0;

            if ($request->boolean('set_maintenance') && $machine->status !== 'maintenance') {
                $machine->update(['status' => 'maintenance']);
                AnalyticsCache::forget();
                $cancelled = $cancellations->cancelUpcomingForMachine($machine, "{$machine->machine_number} is under maintenance");
            }

            return compact('issue', 'cancelled');
        });

        $recipients = User::query()
            ->where('is_active', true)
            ->where('role', 'admin')
            ->whereKeyNot($request->user()->id)
            ->get();

        Notification::send($recipients, new MachineIssueReported($result['issue']));

        return MachineIssueResource::make($result['issue']->load('machine'))
            ->additional(['meta' => ['cancelled_bookings' => $result['cancelled']]])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * GET /api/machine-issues?status=open&machine_id=
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', MachineIssue::class);
        $this->validateListQuery($request, ['machine_id' => ['sometimes', 'nullable', 'integer']]);

        $issues = MachineIssue::query()
            ->with(['machine', 'reporter'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('machine_id'), fn ($q) => $q->where('machine_id', $request->integer('machine_id')))
            ->latest()
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return MachineIssueResource::collection($issues);
    }

    /**
     * PATCH /api/machine-issues/{machineIssue} — open, in_progress or resolved.
     *
     * Starting work takes the machine out of service (maintenance) and cancels its upcoming
     * bookings without a strike; resolving puts it back to available unless another issue on the
     * same machine is still being worked on. Staff and admins do the same.
     */
    public function update(UpdateMachineIssueRequest $request, MachineIssue $machineIssue, CancellationService $cancellations): MachineIssueResource
    {
        $status = $request->validated('status');
        $resolved = $status === 'resolved';

        $cancelled = DB::transaction(function () use ($request, $machineIssue, $cancellations, $status, $resolved) {
            $machineIssue->update([
                'status' => $status,
                'resolution_note' => $request->validated('resolution_note', $machineIssue->resolution_note),
                'resolved_by' => $resolved ? $request->user()->id : null,
                'resolved_at' => $resolved ? now() : null,
            ]);

            $machine = Machine::query()->lockForUpdate()->find($machineIssue->machine_id);
            if (! $machine) {
                return 0;
            }

            if ($status === 'in_progress' && $machine->status !== 'maintenance') {
                $machine->update(['status' => 'maintenance']);
                AnalyticsCache::forget();

                return $cancellations->cancelUpcomingForMachine($machine, "{$machine->machine_number} is under maintenance");
            }

            if ($resolved && $machine->status === 'maintenance') {
                $stillBeingFixed = MachineIssue::query()
                    ->where('machine_id', $machine->id)
                    ->where('status', 'in_progress')
                    ->whereKeyNot($machineIssue->id)
                    ->exists();

                if (! $stillBeingFixed) {
                    $machine->update(['status' => 'available']);
                    AnalyticsCache::forget();
                }
            }

            return 0;
        });

        return (new MachineIssueResource($machineIssue->load(['machine', 'reporter'])))
            ->additional(['meta' => ['cancelled_bookings' => $cancelled]]);
    }
}
