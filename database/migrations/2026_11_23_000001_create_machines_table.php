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
        Schema::create('machines', function (Blueprint $table) {
            $table->id();
            $table->string('machine_number')->unique();
            $table->string('machine_type'); // 'washer' or 'dryer'
            $table->unsignedInteger('capacity_kg')->default(10);
            $table->decimal('price', 8, 2)->default(0.00);
            $table->string('status')->default('available'); // 'available', 'in_use', 'maintenance'
            $table->softDeletes();
            $table->timestamps();

            // Indexes for searching and filtering (Requirement 2)
            $table->index('machine_type');
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('machines');
    }
};
