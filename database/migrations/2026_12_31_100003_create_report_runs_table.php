<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('work_actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('base_version_no')->nullable();
            $table->string('timezone', 64);
            $table->string('client_name');
            $table->string('page_id', 64)->nullable();
            $table->string('page_name')->nullable();
            $table->string('instagram_id', 64)->nullable();
            $table->string('instagram_username')->nullable();
            $table->date('comparison_start');
            $table->date('comparison_end');
            $table->timestamp('cutoff_at');
            $table->boolean('is_provisional')->default(false);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->string('state', 32)->default('queued');
            $table->string('stage', 32)->default('verifying');
            $table->timestamp('available_at')->nullable();
            $table->uuid('lease_id')->nullable();
            $table->timestamp('lease_until')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('error_code', 64)->nullable();
            $table->text('checkpoint')->nullable();
            $table->json('evidence')->nullable();
            $table->json('draft')->nullable();
            $table->timestamps();

            $table->unique(['report_id', 'id'], 'report_runs_report_id_id_unique');
            $table->index(['state', 'available_at'], 'report_runs_state_available_idx');
            $table->index(['report_id', 'created_at'], 'report_runs_report_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_runs');
    }
};
