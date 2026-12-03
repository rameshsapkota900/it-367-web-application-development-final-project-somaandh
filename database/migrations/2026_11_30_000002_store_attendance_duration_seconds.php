<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->unsignedBigInteger('duration_seconds')->nullable();
        });

        DB::table('attendance_records')
            ->whereNotNull('clock_out')
            ->orderBy('id')
            ->chunkById(500, function ($records) {
                foreach ($records as $record) {
                    $seconds = Carbon::parse($record->clock_out)->getTimestamp()
                        - Carbon::parse($record->clock_in)->getTimestamp();

                    DB::table('attendance_records')
                        ->where('id', $record->id)
                        ->update(['duration_seconds' => max(0, $seconds)]);
                }
            });

        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropColumn('total_hours');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->decimal('total_hours', 5, 2)->nullable();
        });

        DB::table('attendance_records')
            ->whereNotNull('duration_seconds')
            ->orderBy('id')
            ->chunkById(500, function ($records) {
                foreach ($records as $record) {
                    DB::table('attendance_records')
                        ->where('id', $record->id)
                        ->update([
                            'total_hours' => round((int) $record->duration_seconds / 3600, 2),
                        ]);
                }
            });

        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropColumn('duration_seconds');
        });
    }
};
