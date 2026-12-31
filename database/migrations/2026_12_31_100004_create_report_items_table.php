<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('run_id')->constrained('report_runs')->cascadeOnDelete();
            $table->string('platform', 20);
            $table->string('asset_id', 64);
            $table->string('external_id', 128);
            $table->timestamp('published_at');
            $table->string('format', 32);
            $table->text('permalink')->nullable();
            $table->text('excerpt')->nullable();
            $table->timestamp('measured_at')->nullable();
            $table->unsignedBigInteger('views')->nullable();
            $table->string('scope', 24)->default('unknown');
            $table->unsignedBigInteger('organic_views')->nullable();
            $table->unsignedBigInteger('paid_views')->nullable();
            $table->string('eligibility_reason', 64)->nullable();
            $table->string('source_status', 32)->default('measured');
            $table->timestamps();

            $table->unique(['run_id', 'platform', 'asset_id', 'external_id'], 'report_items_dedup_unique');
            $table->index(['run_id', 'platform', 'published_at'], 'report_items_run_platform_pub_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_items');
    }
};
