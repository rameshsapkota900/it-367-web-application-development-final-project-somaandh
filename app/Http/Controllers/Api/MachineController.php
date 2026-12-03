<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMachineRequest;
use App\Http\Requests\UpdateMachineRequest;
use App\Http\Resources\MachineResource;
use App\Models\Machine;
use App\Services\CancellationService;
use App\Support\AnalyticsCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class MachineController extends Controller
{
    /**
     * Display a listing of machines with search, filters, sorting, and pagination.
     *
     * Combinable query parameters:
     * - ?machine_type=washer|dryer
     * - ?status=available|in_use|maintenance
     * - ?search=WM-01
     * - ?sort=-created_at|price|-price|capacity_kg
     * - ?per_page=10
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Machine::class);

        $this->validateListQuery($request, [
            'type' => ['sometimes', 'nullable', 'string', 'max:20'],
            'machine_type' => ['sometimes', 'nullable', 'string', 'max:20'],
        ]);

        $query = Machine::query();

        // Filter by machine type (accept both ?machine_type= and ?type= for convenience)
        $typeParam = $request->input('machine_type') ?? $request->input('type');
        if ($typeParam) {
            $query->where('machine_type', $typeParam);
        }

        // Filter by operational status
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        // Search by machine code/number (case-insensitive: "wm-01" finds "WM-01")
        if ($request->filled('search')) {
            $query->whereLike('machine_number', '%'.$request->input('search').'%');
        }

        // Sortable fields (default: machine_number ASC)
        $sort = $request->input('sort', 'machine_number');
        $direction = 'asc';
        if (str_starts_with($sort, '-')) {
            $direction = 'desc';
            $sort = substr($sort, 1);
        }

        $allowedSorts = ['machine_number', 'machine_type', 'capacity_kg', 'price', 'status', 'created_at'];
        if (in_array($sort, $allowedSorts, true)) {
            $query->orderBy($sort, $direction);
        } else {
            $query->orderBy('machine_number', 'asc');
        }

        $machines = $query->paginate($request->integer('per_page', 10));

        return MachineResource::collection($machines);
    }

    /**
     * Store a newly created machine in storage.
     */
    public function store(StoreMachineRequest $request): JsonResponse
    {
        Gate::authorize('create', Machine::class);

        $machine = Machine::create($request->validated());
        AnalyticsCache::forget();

        return (new MachineResource($machine))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Display the specified machine.
     */
    public function show(Machine $machine): MachineResource
    {
        Gate::authorize('view', $machine);

        return new MachineResource($machine);
    }

    /**
     * Update the specified machine in storage.
     */
    public function update(UpdateMachineRequest $request, Machine $machine, CancellationService $cancellations): JsonResponse
    {
        Gate::authorize('update', $machine);

        $wasBookable = $machine->isBookable();
        $machine->update($request->validated());
        AnalyticsCache::forget();

        // Going into maintenance / out of service cancels upcoming bookings (no strike, students notified)
        $cancelled = $wasBookable && ! $machine->isBookable()
            ? $cancellations->cancelUpcomingForMachine($machine, "{$machine->machine_number} is ".($machine->isUnderMaintenance() ? 'under maintenance' : 'out of service'))
            : 0;

        return MachineResource::make($machine->fresh())
            ->additional(['meta' => ['cancelled_bookings' => $cancelled]])
            ->response();
    }

    /**
     * Replace the machine's QR check-in secret (admin). The old printed code stops working.
     */
    public function regenerateQrToken(Machine $machine): MachineResource
    {
        Gate::authorize('delete', $machine); // admin only, same as delete

        $machine->regenerateQrToken();

        return new MachineResource($machine);
    }

    /**
     * Remove (soft delete) the specified machine from storage.
     */
    public function destroy(Machine $machine, CancellationService $cancellations): Response
    {
        Gate::authorize('delete', $machine);

        DB::transaction(function () use ($machine, $cancellations) {
            // Upcoming bookings on a removed machine are cancelled (no strike, students notified)
            $cancellations->cancelUpcomingForMachine($machine, "{$machine->machine_number} was removed from service");
            $machine->delete();
        });

        AnalyticsCache::forget();

        return response()->noContent();
    }
}
