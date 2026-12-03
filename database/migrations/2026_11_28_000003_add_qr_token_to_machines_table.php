<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Each machine gets a secret token printed inside its check-in QR code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->string('qr_token', 64)->nullable()->unique()->after('status');
        });

        // Give machines that already exist their own token
        DB::table('machines')->whereNull('qr_token')->orderBy('id')->each(function ($machine) {
            DB::table('machines')->where('id', $machine->id)->update(['qr_token' => Str::random(32)]);
        });
    }

    public function down(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->dropUnique(['qr_token']);
            $table->dropColumn('qr_token');
        });
    }
};
