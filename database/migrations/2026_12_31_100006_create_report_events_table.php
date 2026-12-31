<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('report_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('run_id')->nullable()->constrained('report_runs')->nullOnDelete();
            $table->foreignId('version_id')->nullable()->constrained('report_versions')->nullOnDelete();
            $table->string('kind', 48);
            $table->string('outcome', 32);
            $table->uuid('request_id')->nullable()->unique('report_events_request_id_unique');
            $table->timestamp('occurred_at');
            $table->unsignedInteger('duration_ms')->nullable();
            $table->json('context')->nullable();
            $table->timestamps();

            $table->index(['report_id', 'occurred_at'], 'report_events_report_occurred_idx');
            $table->index(['actor_id', 'occurred_at'], 'report_events_actor_occurred_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_events');
    }
};
