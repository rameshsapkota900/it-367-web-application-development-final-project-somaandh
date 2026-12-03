<?php

namespace App\Services;

use App\Models\OperatingHour;
use App\Models\SpecialClosure;
use App\Models\User;
use App\Notifications\ScheduleAnnouncement;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Announces a change of the laundry's schedule to every active student, staff member and admin
 * (including whoever made the change, so it also shows in their own list), so it appears in the
 * bell and as a pop-up as soon as it is saved, not only for the students whose bookings it cancels.
 */
class AnnouncementService
{
    public function closureAdded(SpecialClosure $closure): void
    {
        $this->send(
            "Laundry closed: {$closure->closure_name}",
            $this->closureText($closure).' Bookings in that time are cancelled automatically and never count as missed.',
            ['closure_id' => $closure->id],
        );
    }

    public function closureChanged(SpecialClosure $closure): void
    {
        $this->send(
            "Closure changed: {$closure->closure_name}",
            $this->closureText($closure).' Bookings that no longer fit are cancelled automatically and never count as missed.',
            ['closure_id' => $closure->id],
        );
    }

    public function closureRemoved(SpecialClosure $closure): void
    {
        $this->send(
            "Closure removed: {$closure->closure_name}",
            "The laundry is open again for {$closure->windowLabel(now())}.",
            ['closure_id' => $closure->id],
        );
    }

    public function hoursChanged(OperatingHour $hours): void
    {
        $day = ucfirst(strtolower($hours->day_of_week));

        $message = $hours->is_closed
            ? "The laundry is now closed on {$day}s."
            : sprintf('On %ss the laundry is open %s to %s.', $day, substr((string) $hours->opening_time, 0, 5), substr((string) $hours->closing_time, 0, 5));

        $this->send("Opening hours changed: {$day}", $message, ['day_of_week' => strtolower($hours->day_of_week)]);
    }

    protected function closureText(SpecialClosure $closure): string
    {
        $text = $closure->windowLabel(now()).($closure->is_recurring ? ', every year' : '').'.';

        return $closure->reason ? "{$text} {$closure->reason}." : $text;
    }

    /**
     * @param  array<string, mixed>  $details
     */
    protected function send(string $title, string $message, array $details): void
    {
        try {
            User::query()
                ->where('is_active', true)
                ->whereIn('role', ['student', 'staff', 'admin'])
                ->chunkById(200, fn ($users) => Notification::send($users, new ScheduleAnnouncement($title, $message, $details)));
        } catch (Throwable $e) {
            // An announcement problem must never undo the schedule change itself
            report($e);
        }
    }
}
