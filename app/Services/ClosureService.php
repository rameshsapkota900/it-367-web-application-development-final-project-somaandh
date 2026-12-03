<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\OperatingHour;
use App\Models\SpecialClosure;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Holidays/closures and opening-hours changes. Saving one cancels the upcoming
 * bookings it affects (system cancellation: no strike, the student is notified
 * with the reason and a suggested free slot) inside one transaction.
 */
class ClosureService
{
    public function __construct(
        protected ScheduleService $schedule,
        protected CancellationService $cancellations,
        protected AnnouncementService $announcements,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{closure: SpecialClosure, cancelled_bookings: int}
     */
    public function create(array $data, User $by): array
    {
        $result = DB::transaction(function () use ($data, $by) {
            $closure = SpecialClosure::create($data + ['created_by' => $by->id]);

            return ['closure' => $closure, 'cancelled_bookings' => $this->cancelAffected($closure)];
        });

        $this->announcements->closureAdded($result['closure']);

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{closure: SpecialClosure, cancelled_bookings: int}
     */
    public function update(SpecialClosure $closure, array $data): array
    {
        $result = DB::transaction(function () use ($closure, $data) {
            $closure->update($data);

            return ['closure' => $closure->fresh(), 'cancelled_bookings' => $this->cancelAffected($closure)];
        });

        $this->announcements->closureChanged($result['closure']);

        return $result;
    }

    /**
     * Remove a closure: the room can be booked again and everyone is told.
     */
    public function delete(SpecialClosure $closure): void
    {
        $closure->delete();

        $this->announcements->closureRemoved($closure);
    }

    /**
     * Upcoming confirmed bookings that a closure (saved or not yet saved) would cancel.
     *
     * @return Collection<int, Booking>
     */
    public function affectedBookings(SpecialClosure $closure): Collection
    {
        return $this->upcomingConfirmedBookings()
            ->filter(fn (Booking $b) => $closure->overlaps($b->startsAt(), $b->endsAt()))
            ->values();
    }

    /**
     * After a weekday's hours change, cancel upcoming bookings that no longer fit.
     */
    public function applyHoursChange(OperatingHour $hours): int
    {
        $day = strtolower($hours->day_of_week);

        $affected = $this->upcomingConfirmedBookings()
            ->filter(fn (Booking $b) => strtolower($b->booking_date->format('l')) === $day)
            ->filter(fn (Booking $b) => $this->schedule->slotProblem($b->machine, $b->startsAt(), $b->endsAt()) !== null)
            ->values();

        $reason = $hours->is_closed
            ? 'the laundry room is now closed on '.ucfirst($day).'s'
            : sprintf(
                'opening hours on %ss changed to %s–%s',
                ucfirst($day),
                substr((string) $hours->opening_time, 0, 5),
                substr((string) $hours->closing_time, 0, 5),
            );

        return $this->cancellations->cancelMany($affected, $reason);
    }

    protected function cancelAffected(SpecialClosure $closure): int
    {
        $reason = $closure->reason
            ? "{$closure->closure_name} – {$closure->reason}"
            : "{$closure->closure_name} ({$closure->windowLabel(now())})";

        return $this->cancellations->cancelMany($this->affectedBookings($closure), $reason);
    }

    /**
     * @return Collection<int, Booking>
     */
    protected function upcomingConfirmedBookings(): Collection
    {
        $now = Carbon::now();

        return Booking::query()
            ->where('status', 'confirmed')
            ->whereDate('booking_date', '>=', $now->toDateString())
            ->with(['machine', 'student'])
            ->orderBy('booking_date')
            ->orderBy('start_time')
            ->get()
            ->filter(fn (Booking $b) => $b->startsAt()->isFuture())
            ->values();
    }
}
