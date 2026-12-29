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
        Schema::table('clients', function (Blueprint $table): void {
            $table->dropColumn('weekly_schedule');
        });
    }

    /**
     * Restores the column only. Restore former settings from a backup.
     */
    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table): void {
            $table->json('weekly_schedule')->nullable();
        });
    }
};
