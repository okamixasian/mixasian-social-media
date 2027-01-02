<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_content_publications', function (Blueprint $table) {
            $table->uuid('cancellation_token')->nullable();
            $table->dateTime('cancellation_started_at')->nullable();
            $table->dateTime('cancellation_confirmed_at')->nullable();
            $table->index(['status', 'cancellation_started_at'], 'publication_cancellation_age');
        });
        Schema::table('publication_tasks', function (Blueprint $table) {
            $table->index(['status', 'scheduled_at'], 'task_callback_age');
        });
    }

    public function down(): void
    {
        Schema::table('publication_tasks', function (Blueprint $table) {
            $table->dropIndex('task_callback_age');
        });
        Schema::table('client_content_publications', function (Blueprint $table) {
            $table->dropIndex('publication_cancellation_age');
            $table->dropColumn(['cancellation_token', 'cancellation_started_at', 'cancellation_confirmed_at']);
        });
    }
};
