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
        Schema::create('special_closures', function (Blueprint $table) {
            $table->id();
            $table->string('closure_name');
            $table->string('start_day');
            $table->time('start_time')->default('00:00:00');
            $table->string('end_day');
            $table->time('end_time')->default('23:59:59');
            $table->boolean('is_recurring')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('special_closures');
    }
};
