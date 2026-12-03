<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Assigning staff to machines was removed from the application, so its table goes too.
     * Databases that never had it (new installs) are not affected.
     */
    public function up(): void
    {
        Schema::dropIfExists('staff_machine_assignments');
    }

    /**
     * Brings back an empty table with the columns the feature used (no data is restored).
     */
    public function down(): void
    {
        Schema::create('staff_machine_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('machine_id')->constrained()->cascadeOnDelete();
            $table->timestamp('assigned_at')->useCurrent();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['staff_id', 'machine_id']);
        });
    }
};
