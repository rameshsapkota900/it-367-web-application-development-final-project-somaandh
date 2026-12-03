<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Holidays and closures carry a reason shown to students, a type, and who created them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('special_closures', function (Blueprint $table) {
            $table->text('reason')->nullable()->after('closure_name');
            $table->string('type', 20)->default('holiday')->after('reason'); // holiday | maintenance | event | emergency
            $table->foreignId('created_by')->nullable()->after('is_recurring')->constrained('users')->nullOnDelete();

            $table->index(['start_day', 'end_day']);
        });
    }

    public function down(): void
    {
        Schema::table('special_closures', function (Blueprint $table) {
            $table->dropIndex(['start_day', 'end_day']);
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['reason', 'type']);
        });
    }
};
