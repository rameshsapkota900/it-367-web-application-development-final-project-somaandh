<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Check-in (QR or staff), no-shows, system cancellations, walk-ins and
 * "already notified" markers so reminders are sent only once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('checked_in_at')->nullable()->after('cancellation_reason');
            $table->string('check_in_method', 10)->nullable()->after('checked_in_at'); // qr | staff
            $table->foreignId('checked_in_by')->nullable()->after('check_in_method')->constrained('users')->nullOnDelete();
            $table->timestamp('no_show_at')->nullable()->after('checked_in_by');
            $table->foreignId('cancelled_by')->nullable()->after('no_show_at')->constrained('users')->nullOnDelete();
            $table->boolean('is_walk_in')->default(false)->after('cancelled_by');
            $table->timestamp('reminder_sent_at')->nullable()->after('is_walk_in');
            $table->timestamp('check_in_notified_at')->nullable()->after('reminder_sent_at');
            $table->timestamp('finished_notified_at')->nullable()->after('check_in_notified_at');

            $table->index(['machine_id', 'booking_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['machine_id', 'booking_date', 'status']);
            $table->dropConstrainedForeignId('checked_in_by');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn([
                'checked_in_at', 'check_in_method', 'no_show_at', 'is_walk_in',
                'reminder_sent_at', 'check_in_notified_at', 'finished_notified_at',
            ]);
        });
    }
};
