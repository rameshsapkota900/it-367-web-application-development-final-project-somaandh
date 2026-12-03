<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\WaitlistEntry;
use App\Notifications\BookingCancelledBySystem;
use App\Notifications\WaitlistSlotAvailable;
use App\Support\AnalyticsCache;
use App\Support\SafeNotify;
use Illuminate\Support\Collection;

/**
 * Cancellations made by the system (holiday, opening-hours change, machine
 * maintenance, a ban). These never count as a strike; the student is told why
 * and offered the next free slot.
 *
 * A freed slot is offered to the waitlist only when somebody else could really
 * use it. A closure, an hours change or a broken machine removes the slot for
 * everyone, so those cancellations do not notify the waitlist.
 */
class CancellationService
{
    public function __construct(protected ScheduleService $schedule) {}

    public function cancelBySystem(Booking $booking, string $reason, bool $offerSlotToWaitlist = false): void
    {
        $booking->loadMissing('machine', 'student');

        $booking->update([
            'status' => 'cancelled_by_system',
            'cancellation_reason' => $reason,
            'cancelled_by' => auth()->id(),
        ]);

        $suggestion = $this->schedule->nextFreeSlot($booking->machine->machine_type, $booking->booking_date->copy()->max(now()));

        SafeNotify::send($booking->student, new BookingCancelledBySystem($booking, $reason, $suggestion));

        if ($offerSlotToWaitlist) {
            $this->slotFreed($booking);
        } else {
            AnalyticsCache::forget();
        }
    }

    /**
     * Cancel every upcoming confirmed booking on a machine (maintenance / retired).
     */
    public function cancelUpcomingForMachine(Machine $machine, string $reason): int
    {
        $bookings = Booking::query()
            ->where('machine_id', $machine->id)
            ->where('status', 'confirmed')
            ->whereDate('booking_date', '>=', now()->toDateString())
            ->with(['machine', 'student'])
            ->get()
            ->filter(fn (Booking $b) => $b->startsAt()->isFuture());

        $bookings->each(fn (Booking $b) => $this->cancelBySystem($b, $reason));

        return $bookings->count();
    }

    /**
     * Cancel a list of bookings with the same reason.
     *
     * @param  Collection<int, Booking>  $bookings
     */
    public function cancelMany(Collection $bookings, string $reason, bool $offerSlotsToWaitlist = false): int
    {
        $bookings->each(fn (Booking $b) => $this->cancelBySystem($b, $reason, $offerSlotsToWaitlist));

        return $bookings->count();
    }

    /**
     * A slot was released (cancel, no-show, ban): refresh analytics and tell the
     * first student waiting for that machine type and date. A slot that has
     * already started is of no use to the waitlist.
     */
    public function slotFreed(Booking $booking): void
    {
        AnalyticsCache::forget();

        if (! $booking->startsAt()->isFuture()) {
            return;
        }

        $booking->loadMissing('machine');

        // Skip waiters whose account was removed or switched off; the next one gets the slot
        $entry = WaitlistEntry::query()
            ->where('machine_type', $booking->machine->machine_type)
            ->whereDate('booking_date', $booking->booking_date->toDateString())
            ->whereNull('notified_at')
            ->where('user_id', '!=', $booking->student_id)
            ->whereHas('user', fn ($u) => $u->where('is_active', true))
            ->with('user')
            ->oldest()
            ->first();

        if ($entry) {
            $entry->update(['notified_at' => now()]);
            SafeNotify::send($entry->user, new WaitlistSlotAvailable($entry));
        }
    }
}
