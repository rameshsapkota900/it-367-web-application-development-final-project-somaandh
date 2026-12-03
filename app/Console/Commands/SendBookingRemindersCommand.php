<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Notifications\BookingReminder;
use App\Notifications\CheckInWindowOpen;
use App\Notifications\LaundryFinished;
use App\Services\SettingsService;
use App\Support\SafeNotify;
use Illuminate\Console\Command;

/**
 * Runs every minute and sends each notification once per booking:
 *  - reminder before the start (setting reminder_minutes, default 30)
 *  - "check in now" when the check-in window opens (no-show policy on)
 *  - "your laundry is done" when a checked-in booking ends
 */
class SendBookingRemindersCommand extends Command
{
    protected $signature = 'bookings:send-reminders';

    protected $description = 'Send booking reminders, check-in prompts and laundry-finished notices.';

    public function handle(SettingsService $settings): int
    {
        $now = now();
        $sent = ['reminders' => 0, 'check_in' => 0, 'finished' => 0];

        $upcoming = Booking::query()
            ->where('status', 'confirmed')
            ->whereDate('booking_date', '>=', $now->toDateString())
            ->whereDate('booking_date', '<=', $now->copy()->addDay()->toDateString())
            ->where(fn ($q) => $q->whereNull('reminder_sent_at')->orWhereNull('check_in_notified_at'))
            ->with(['machine', 'student'])
            ->get();

        $reminderMinutes = $settings->int('reminder_minutes');
        $checkInBefore = $settings->int('check_in_before_minutes');
        $checkInAfter = $settings->int('check_in_after_minutes');
        $checkInEnabled = $settings->bool('no_show_policy_enabled');

        foreach ($upcoming as $booking) {
            $minutesToStart = $now->diffInMinutes($booking->startsAt(), false);

            if ($booking->reminder_sent_at === null && $minutesToStart > 0 && $minutesToStart <= $reminderMinutes
                && $this->claim($booking, 'reminder_sent_at', $now)) {
                SafeNotify::send($booking->student, new BookingReminder($booking));
                $sent['reminders']++;
            }

            if ($checkInEnabled && $booking->check_in_notified_at === null && $minutesToStart <= $checkInBefore && $minutesToStart > -$checkInAfter
                && $this->claim($booking, 'check_in_notified_at', $now)) {
                SafeNotify::send($booking->student, new CheckInWindowOpen($booking));
                $sent['check_in']++;
            }
        }

        // A checked-in booking is "finished" once its cycle ends. laundry:update-statuses
        // may already have marked it completed in the same minute, so completed counts too.
        // Only the last day is looked at, so a long scheduler outage does not send stale notices.
        Booking::query()
            ->whereIn('status', ['in_progress', 'completed'])
            ->whereNotNull('checked_in_at')
            ->whereNull('finished_notified_at')
            ->whereDate('booking_date', '<=', $now->toDateString())
            ->whereDate('booking_date', '>=', $now->copy()->subDay()->toDateString())
            ->with(['machine', 'student'])
            ->get()
            ->filter(fn (Booking $b) => $b->endsAt()->lte($now) && $b->endsAt()->gte($now->copy()->subHours(6)))
            ->each(function (Booking $booking) use ($now, &$sent) {
                if ($this->claim($booking, 'finished_notified_at', $now)) {
                    SafeNotify::send($booking->student, new LaundryFinished($booking));
                    $sent['finished']++;
                }
            });

        $this->info("Sent {$sent['reminders']} reminders, {$sent['check_in']} check-in prompts, {$sent['finished']} laundry-finished notices.");

        return Command::SUCCESS;
    }

    /**
     * Set a "notice sent" marker only if nobody else set it first. The scheduler and the
     * in-request runner (RunDueJobs) may work at the same moment; only the one that
     * claims the marker sends the notice, so a student never gets it twice.
     * (A query update: tracking markers are not business changes.)
     */
    protected function claim(Booking $booking, string $marker, $now): bool
    {
        $claimed = Booking::query()->whereKey($booking->id)->whereNull($marker)->update([$marker => $now]) === 1;

        if ($claimed) {
            $booking->forceFill([$marker => $now]);
            $booking->syncOriginalAttribute($marker);
        }

        return $claimed;
    }
}
