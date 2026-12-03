<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The demo students used to be seeded with made-up student IDs and rooms. Students now give their own
 * (Account page), so the old demo values are cleared. Only the exact demo values are touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([['student@aiu.edu', '2026001', 'A-101'], ['student2@aiu.edu', '2026002', 'B-204']] as [$email, $studentId, $room]) {
            DB::table('users')->where('email', $email)->where('student_id', $studentId)->update(['student_id' => null]);
            DB::table('users')->where('email', $email)->where('dorm_room', $room)->update(['dorm_room' => null]);
        }
    }

    public function down(): void
    {
        // The made-up values are not restored
    }
};
