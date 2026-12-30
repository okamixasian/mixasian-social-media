<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_content_publications', function (Blueprint $table): void {
            $table->string('delivery_method', 16)->default('legacy');
            $table->string('facebook_schedule_id', 80)->nullable();
            $table->index(['delivery_method', 'status', 'facebook_schedule_id'], 'publication_delivery_status');
        });
    }

    public function down(): void
    {
        if (DB::table('client_content_publications')->where('delivery_method', 'facebook')
            ->whereNotIn('status', ['published', 'failed'])->exists()) {
            throw new RuntimeException('Resolve Facebook schedules before rolling back publication routing.');
        }

        Schema::table('client_content_publications', function (Blueprint $table): void {
            $table->dropIndex('publication_delivery_status');
            $table->dropColumn(['delivery_method', 'facebook_schedule_id']);
        });
    }
};
