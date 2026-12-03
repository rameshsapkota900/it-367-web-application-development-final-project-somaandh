<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The audit log was removed from the application, so its table goes too.
     * Databases that never had it (new installs) are not affected.
     */
    public function up(): void
    {
        Schema::dropIfExists('audit_logs');
    }

    /**
     * Brings back an empty table with the columns the audit log used (no data is restored).
     */
    public function down(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->string('action');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->timestamps();
        });
    }
};
