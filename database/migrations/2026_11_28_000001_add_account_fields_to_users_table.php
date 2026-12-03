<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Account management: deactivation, soft delete, profile fields,
 * forced password change for staff created by an admin, and booking bans.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('role');
            $table->string('phone', 30)->nullable()->after('email');
            $table->string('student_id', 30)->nullable()->after('phone');
            $table->string('dorm_room', 50)->nullable()->after('student_id');
            $table->string('employee_id', 30)->nullable()->after('dorm_room');
            $table->boolean('must_change_password')->default(false)->after('password');
            $table->timestamp('banned_until')->nullable()->after('must_change_password');
            $table->string('ban_reason')->nullable()->after('banned_until');
            $table->softDeletes();

            $table->index(['role', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role', 'is_active']);
            $table->dropSoftDeletes();
            $table->dropColumn([
                'is_active', 'phone', 'student_id', 'dorm_room', 'employee_id',
                'must_change_password', 'banned_until', 'ban_reason',
            ]);
        });
    }
};
