<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each machine has its own cycle length (e.g. WM-01 washes in 30 minutes).
 * A booking's end time is calculated from it: end_time = start_time + cycle_minutes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->unsignedSmallInteger('cycle_minutes')->default(30)->after('price');
        });
    }

    public function down(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->dropColumn('cycle_minutes');
        });
    }
};
