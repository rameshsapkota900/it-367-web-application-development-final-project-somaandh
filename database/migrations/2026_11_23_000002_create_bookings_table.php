<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('machine_id')->constrained('machines')->restrictOnDelete();
            $table->date('booking_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('status')->default('confirmed'); // 'confirmed', 'in_progress', 'completed', 'cancelled'
            $table->string('cancellation_reason')->nullable();
            $table->timestamps();

            // Compound unique constraint: guarantees no double booking on the same machine & slot (BR1)
            $table->unique(['machine_id', 'booking_date', 'start_time'], 'unique_machine_slot_booking');

            // Indexes for fast searching and student dashboard queries
            $table->index(['student_id', 'status']);
            $table->index(['booking_date', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
