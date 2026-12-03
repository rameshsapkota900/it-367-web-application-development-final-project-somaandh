<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\StrikeService;
use Illuminate\Console\Command;

/**
 * Runs every five minutes: clears bans whose end date has passed and tells
 * the student their booking access is back. (A ban already stops applying at
 * banned_until; this only tidies up and sends the notice.)
 */
class ReleaseExpiredBansCommand extends Command
{
    protected $signature = 'bans:release';

    protected $description = 'Clear expired booking bans and notify the students.';

    public function handle(StrikeService $strikes): int
    {
        $released = 0;

        User::query()
            ->whereNotNull('banned_until')
            ->where('banned_until', '<=', now())
            ->get()
            ->each(function (User $user) use ($strikes, &$released) {
                $strikes->unban($user);
                $released++;
            });

        $this->info("Released {$released} expired bans.");

        return Command::SUCCESS;
    }
}
