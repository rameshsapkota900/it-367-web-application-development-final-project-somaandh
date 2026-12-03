<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * BR1 database guard: the old unique index also counted cancelled bookings, so
 * a slot could never be booked again after a cancellation (insert failed with 500).
 * PostgreSQL supports a partial unique index that only covers active bookings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique('unique_machine_slot_booking');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                "CREATE UNIQUE INDEX unique_active_machine_slot_booking
                 ON bookings (machine_id, booking_date, start_time)
                 WHERE status IN ('confirmed', 'in_progress')"
            );
        } else {
            // Other drivers: keep a plain index; BookingService still prevents overlaps.
            Schema::table('bookings', function (Blueprint $table) {
                $table->index(['machine_id', 'booking_date', 'start_time'], 'unique_active_machine_slot_booking');
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS unique_active_machine_slot_booking');
        } else {
            Schema::table('bookings', function (Blueprint $table) {
                $table->dropIndex('unique_active_machine_slot_booking');
            });
        }

        Schema::table('bookings', function (Blueprint $table) {
            $table->unique(['machine_id', 'booking_date', 'start_time'], 'unique_machine_slot_booking');
        });
    }
};
