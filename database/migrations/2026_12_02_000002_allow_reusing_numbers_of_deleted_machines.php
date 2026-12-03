<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A machine is only ever soft deleted, and a deleted machine cannot be restored.
     * Its number (WM-01) must therefore be free again: the number is unique only
     * among machines that are not deleted.
     */
    public function up(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->dropUnique(['machine_number']);
        });

        DB::statement('create unique index machines_machine_number_active_unique on machines (machine_number) where deleted_at is null');
    }

    /**
     * Fails if a deleted machine shares its number with a current one.
     */
    public function down(): void
    {
        DB::statement('drop index if exists machines_machine_number_active_unique');

        Schema::table('machines', function (Blueprint $table) {
            $table->unique('machine_number');
        });
    }
};
