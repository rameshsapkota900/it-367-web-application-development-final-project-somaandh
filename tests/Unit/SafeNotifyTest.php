<?php

namespace Tests\Unit;

use App\Support\SafeNotify;
use Illuminate\Notifications\Notification;
use RuntimeException;
use Tests\TestCase;

/**
 * A failing email must never break the booking, strike or ban that caused it.
 */
class SafeNotifyTest extends TestCase
{
    public function test_a_working_notifiable_receives_the_notification(): void
    {
        $notifiable = new class
        {
            public int $received = 0;

            public function notify(Notification $notification): void
            {
                $this->received++;
            }
        };

        SafeNotify::send($notifiable, new class extends Notification {});

        $this->assertSame(1, $notifiable->received);
    }

    public function test_a_delivery_error_is_swallowed(): void
    {
        $notifiable = new class
        {
            public function notify(Notification $notification): void
            {
                throw new RuntimeException('SMTP server is down');
            }
        };

        SafeNotify::send($notifiable, new class extends Notification {});

        $this->addToAssertionCount(1); // reaching this line means nothing was thrown
    }

    public function test_a_missing_recipient_is_ignored(): void
    {
        SafeNotify::send(null, new class extends Notification {});

        $this->addToAssertionCount(1);
    }
}
