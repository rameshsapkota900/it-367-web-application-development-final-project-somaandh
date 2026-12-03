<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * No-show strikes (rolling window) and student appeals against them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strikes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->string('reason');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete(); // null = system
            $table->timestamp('expires_at');
            // Set when the strike was counted towards a ban (strikes reset after a ban)
            $table->timestamp('reset_at')->nullable();
            $table->timestamp('waived_at')->nullable();
            $table->foreignId('waived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('waive_reason')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'expires_at']);
        });

        Schema::create('strike_appeals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('strike_id')->unique()->constrained('strikes')->cascadeOnDelete(); // one appeal per strike
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('message');
            $table->string('status', 10)->default('pending'); // pending | approved | rejected
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('strike_appeals');
        Schema::dropIfExists('strikes');
    }
};
