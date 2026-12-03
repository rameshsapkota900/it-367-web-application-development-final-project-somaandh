<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\OperatingHour;
use App\Models\SpecialClosure;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Answers "is the laundry open?", "can this slot be booked?" and "which start
 * times are free?" from the weekly hours, the special closures and the bookings.
 * BookingService, the availability endpoints and the closure tools all use it,
 * so the rules are defined once.
 */
class ScheduleService
{
    public function __construct(protected SettingsService $settings) {}

    /**
     * The opening hours row for that weekday (null = no restriction configured).
     */
    public function hoursFor(Carbon $date): ?OperatingHour
    {
        return OperatingHour::query()
            ->whereRaw('LOWER(day_of_week) = ?', [strtolower($date->format('l'))])
            ->first();
    }

    /**
     * Closures that can affect the given day (recurring ones are checked by date in PHP).
     *
     * @return Collection<int, SpecialClosure>
     */
    public function closuresAround(Carbon $from, Carbon $to): Collection
    {
        return SpecialClosure::query()
            ->where(function ($query) use ($from, $to) {
                $query->where('is_recurring', true)
                    ->orWhere(function ($q) use ($from, $to) {
                        $q->where('start_day', '<=', $to->toDateString())
                            ->where('end_day', '>=', $from->toDateString());
                    });
            })
            ->orderBy('start_day')
            ->get()
            ->filter(fn (SpecialClosure $closure) => $closure->overlaps($from, $to))
            ->values();
    }

    /**
     * Why a slot cannot be booked because of hours or closures, or null if it fits.
     *
     * @return array{field: string, message: string}|null
     */
    public function slotProblem(Machine $machine, Carbon $startAt, Carbon $endAt): ?array
    {
        $dayName = $startAt->format('l');

        if (! $endAt->isSameDay($startAt)) {
            return ['field' => 'start_time', 'message' => "This machine's {$machine->cycle_minutes}-minute cycle would finish after midnight."];
        }

        $hours = $this->hoursFor($startAt);

        if ($hours) {
            if ($hours->is_closed) {
                return ['field' => 'booking_date', 'message' => "The laundry room is closed on {$dayName}s."];
            }

            $opening = Carbon::parse($hours->opening_time)->format('H:i:s');
            $closing = Carbon::parse($hours->closing_time)->format('H:i:s');
            $start = $startAt->format('H:i:s');
            $end = $endAt->format('H:i:s');

            if ($start < $opening) {
                return ['field' => 'start_time', 'message' => sprintf('The laundry opens at %s on %s.', substr($opening, 0, 5), $dayName)];
            }

            if ($end > $closing) {
                $lastStart = Carbon::parse($closing)->subMinutes($machine->cycle_minutes)->format('H:i');

                return ['field' => 'start_time', 'message' => sprintf(
                    'The laundry closes at %s on %s. With a %d-minute cycle, the last start time for %s is %s.',
                    substr($closing, 0, 5),
                    $dayName,
                    $machine->cycle_minutes,
                    $machine->machine_number,
                    $lastStart,
                )];
            }
        }

        $closure = $this->closuresAround($startAt, $endAt)->first();

        if ($closure) {
            return ['field' => 'booking_date', 'message' => $closure->blockingMessage($startAt)];
        }

        return null;
    }

    /**
     * Free start times for a machine on a date, on the configured step (e.g. every 15 minutes).
     *
     * @return array{date: string, machine_id: int, cycle_minutes: int, step_minutes: int, slots: list<array{start_time: string, end_time: string}>, closed_reason: string|null}
     */
    public function availableSlots(Machine $machine, Carbon $date): array
    {
        $date = $date->copy()->startOfDay();
        $step = $this->settings->int('start_time_step_minutes');
        $result = [
            'date' => $date->toDateString(),
            'machine_id' => $machine->id,
            'cycle_minutes' => $machine->cycle_minutes,
            'step_minutes' => $step,
            'slots' => [],
            'closed_reason' => null,
        ];

        if (! $machine->isBookable()) {
            $result['closed_reason'] = "{$machine->machine_number} is under maintenance.";

            return $result;
        }

        $hours = $this->hoursFor($date);

        if ($hours?->is_closed) {
            $result['closed_reason'] = "The laundry room is closed on {$date->format('l')}s.";

            return $result;
        }

        $bookings = Booking::query()
            ->where('machine_id', $machine->id)
            ->whereDate('booking_date', $date->toDateString())
            ->whereIn('status', Booking::ACTIVE_STATUSES)
            ->get(['start_time', 'end_time']);

        $closures = $this->closuresAround($date, $date->copy()->endOfDay());
        $result['slots'] = $this->freeSlots($machine, $date, $hours, $bookings, $closures, $step);

        if ($result['slots'] === [] && $closures->isNotEmpty()) {
            $result['closed_reason'] = $closures->first()->blockingMessage($date);
        }

        return $result;
    }

    /**
     * The earliest free slot on any bookable machine of a type, searching forward.
     * Hours, closures and bookings for the whole period are loaded once (a bulk
     * cancellation calls this for every booking, so it must stay cheap).
     *
     * @return array{machine_id: int, machine_number: string, booking_date: string, start_time: string}|null
     */
    public function nextFreeSlot(string $machineType, Carbon $from, ?int $excludeMachineId = null, int $days = 7): ?array
    {
        $machines = Machine::query()
            ->where('machine_type', $machineType)
            ->whereNotIn('status', ['maintenance', 'out_of_service'])
            ->when($excludeMachineId, fn ($q) => $q->where('id', '!=', $excludeMachineId))
            ->orderBy('machine_number')
            ->get();

        if ($machines->isEmpty()) {
            return null;
        }

        $first = $from->copy()->startOfDay();
        $last = $first->copy()->addDays($days - 1);
        $step = $this->settings->int('start_time_step_minutes');
        $hours = OperatingHour::all()->keyBy(fn (OperatingHour $h) => strtolower($h->day_of_week));
        $closures = $this->closuresAround($first, $last->copy()->endOfDay());
        $bookings = Booking::query()
            ->whereIn('machine_id', $machines->pluck('id'))
            ->whereDate('booking_date', '>=', $first->toDateString())
            ->whereDate('booking_date', '<=', $last->toDateString())
            ->whereIn('status', Booking::ACTIVE_STATUSES)
            ->get(['machine_id', 'booking_date', 'start_time', 'end_time'])
            ->groupBy(fn (Booking $b) => $b->machine_id.'|'.$b->booking_date->toDateString());

        for ($date = $first->copy(); $date->lte($last); $date->addDay()) {
            $dayHours = $hours->get(strtolower($date->format('l')));

            if ($dayHours?->is_closed) {
                continue;
            }

            $best = null;

            foreach ($machines as $machine) {
                $taken = $bookings->get($machine->id.'|'.$date->toDateString(), collect());
                $slot = $this->freeSlots($machine, $date, $dayHours, $taken, $closures, $step, limit: 1)[0] ?? null;

                if ($slot && ($best === null || $slot['start_time'] < $best['start_time'])) {
                    $best = [
                        'machine_id' => $machine->id,
                        'machine_number' => $machine->machine_number,
                        'booking_date' => $date->toDateString(),
                        'start_time' => $slot['start_time'],
                    ];
                }
            }

            if ($best) {
                return $best;
            }
        }

        return null;
    }

    /**
     * Free slots on one day, calculated in memory from already loaded data.
     *
     * @param  Collection<int, Booking>  $bookings  active bookings of this machine on this day
     * @param  Collection<int, SpecialClosure>  $closures
     * @return list<array{start_time: string, end_time: string}>
     */
    protected function freeSlots(Machine $machine, Carbon $date, ?OperatingHour $hours, Collection $bookings, Collection $closures, int $step, ?int $limit = null): array
    {
        $dayStart = $hours ? $date->copy()->setTimeFromTimeString($hours->opening_time) : $date->copy()->startOfDay();
        $dayEnd = $hours ? $date->copy()->setTimeFromTimeString($hours->closing_time) : $date->copy()->endOfDay();
        $day = $date->toDateString();

        $taken = $bookings->map(fn (Booking $b) => [Carbon::parse($day.' '.$b->start_time), Carbon::parse($day.' '.$b->end_time)]);
        $slots = [];

        for ($start = $dayStart->copy(); $start->copy()->addMinutes($machine->cycle_minutes)->lte($dayEnd); $start->addMinutes($step)) {
            $end = $start->copy()->addMinutes($machine->cycle_minutes);

            if ($start->isPast() || ! $end->isSameDay($start)) {
                continue;
            }

            $busy = $taken->contains(fn (array $slot) => $start->lt($slot[1]) && $end->gt($slot[0]));
            $closed = $closures->contains(fn (SpecialClosure $closure) => $closure->overlaps($start, $end));

            if (! $busy && ! $closed) {
                $slots[] = ['start_time' => $start->format('H:i'), 'end_time' => $end->format('H:i')];

                if ($limit !== null && count($slots) >= $limit) {
                    break;
                }
            }
        }

        return $slots;
    }

    /**
     * Facility status for a date: hours, whether it is open right now, the
     * closure in force (title, reason, from–to) and the next closures.
     *
     * @return array<string, mixed>
     */
    public function facilityStatus(Carbon $date): array
    {
        $now = now();
        $hours = $this->hoursFor($date);
        $currentClosure = $this->closuresAround($now, $now->copy()->addSecond())->first();

        $isOpenNow = false;
        $todayHours = $this->hoursFor($now);
        if ($todayHours && ! $todayHours->is_closed && $currentClosure === null) {
            $isOpenNow = $now->format('H:i:s') >= Carbon::parse($todayHours->opening_time)->format('H:i:s')
                && $now->format('H:i:s') < Carbon::parse($todayHours->closing_time)->format('H:i:s');
        }

        $upcoming = $this->closuresAround($now, $now->copy()->addDays(30))
            ->reject(fn (SpecialClosure $c) => $currentClosure && $c->id === $currentClosure->id)
            ->take(5)
            ->map(fn (SpecialClosure $c) => $this->closurePayload($c, $now))
            ->values()
            ->all();

        return [
            'date' => $date->toDateString(),
            'now' => $now->toIso8601String(),
            'is_open_now' => $isOpenNow,
            'hours' => $hours ? [
                'day_of_week' => strtolower($hours->day_of_week),
                'opens_at' => substr((string) $hours->opening_time, 0, 5),
                'closes_at' => substr((string) $hours->closing_time, 0, 5),
                'is_closed' => (bool) $hours->is_closed,
            ] : null,
            'current_closure' => $currentClosure ? $this->closurePayload($currentClosure, $now) : null,
            'closures_on_date' => $this->closuresAround($date->copy()->startOfDay(), $date->copy()->endOfDay())
                ->map(fn (SpecialClosure $c) => $this->closurePayload($c, $date))
                ->values()
                ->all(),
            'upcoming_closures' => $upcoming,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function closurePayload(SpecialClosure $closure, Carbon $reference): array
    {
        [$from, $to] = $closure->window($reference);

        return [
            'id' => $closure->id,
            'title' => $closure->closure_name,
            'reason' => $closure->reason,
            'type' => $closure->type,
            'from' => $from->toIso8601String(),
            'to' => $to->toIso8601String(),
            'label' => $closure->windowLabel($reference),
            'is_recurring' => $closure->is_recurring,
        ];
    }

    /**
     * Live board: one row per machine with a badge for the given moment.
     *
     * @return list<array<string, mixed>>
     */
    public function machineBoard(Carbon $date, ?string $type = null): array
    {
        $now = now();
        $isToday = $date->isSameDay($now);
        $facility = $this->facilityStatus($date);

        $machines = Machine::query()
            ->when($type, fn ($q) => $q->where('machine_type', $type))
            ->where('status', '!=', 'out_of_service')
            ->orderBy('machine_number')
            ->get();

        $bookings = Booking::query()
            ->whereIn('machine_id', $machines->pluck('id'))
            ->whereDate('booking_date', $date->toDateString())
            ->whereIn('status', Booking::ACTIVE_STATUSES)
            ->orderBy('start_time')
            ->get()
            ->groupBy('machine_id');

        return $machines->map(function (Machine $machine) use ($bookings, $now, $isToday, $facility, $date) {
            $slots = ($bookings[$machine->id] ?? collect())->map(fn (Booking $b) => [
                'start_time' => substr((string) $b->start_time, 0, 5),
                'end_time' => substr((string) $b->end_time, 0, 5),
                'status' => $b->status,
            ])->values();

            $current = $isToday ? $slots->first(fn ($s) => $s['start_time'] <= $now->format('H:i') && $s['end_time'] > $now->format('H:i')) : null;
            $next = $slots->first(fn ($s) => ! $isToday || $s['start_time'] > $now->format('H:i'));

            [$badge, $detail] = match (true) {
                $isToday && $facility['current_closure'] !== null => ['closed_holiday', $facility['current_closure']['title'].' · until '.$facility['current_closure']['label']],
                $isToday && ! $facility['is_open_now'] => ['closed', $facility['hours'] ? 'Opens '.$facility['hours']['opens_at'] : 'Closed'],
                $machine->isUnderMaintenance() => ['maintenance', 'Under maintenance'],
                $current !== null || ($isToday && $machine->status === 'in_use') => ['in_use', $current ? 'Free at '.$current['end_time'] : 'In use'],
                $isToday && $next !== null && Carbon::parse($date->toDateString().' '.$next['start_time'])->diffInMinutes($now, true) <= 30 => ['reserved_soon', 'Booked at '.$next['start_time']],
                default => ['available', $next ? 'Next booking '.$next['start_time'] : 'No bookings'],
            };

            return [
                'id' => $machine->id,
                'machine_number' => $machine->machine_number,
                'machine_type' => $machine->machine_type,
                'capacity_kg' => $machine->capacity_kg,
                'cycle_minutes' => $machine->cycle_minutes,
                'price' => (float) $machine->price,
                'status' => $machine->status,
                'badge' => $badge,
                'detail' => $detail,
                'booked_slots' => $slots->all(),
            ];
        })->values()->all();
    }
}
