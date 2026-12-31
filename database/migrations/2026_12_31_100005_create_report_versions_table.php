<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('run_id');
            $table->unsignedInteger('version_no');
            $table->unsignedInteger('parent_version_no')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('origin', 24);
            $table->json('narrative');
            $table->string('model_name', 64)->nullable();
            $table->string('prompt_version', 32)->nullable();
            $table->string('layout_version', 32)->default('v1');
            $table->json('template');
            $table->timestamp('expires_at');
            $table->string('pdf_state', 24)->default('pending');
            $table->string('file_key')->nullable()->unique();
            $table->unsignedInteger('page_count')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->uuid('render_id')->nullable();
            $table->timestamp('render_until')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->timestamps();

            $table->foreign(['report_id', 'run_id'], 'report_versions_report_run_fk')
                ->references(['report_id', 'id'])
                ->on('report_runs')
                ->cascadeOnDelete();
            $table->unique(['report_id', 'version_no'], 'report_versions_report_ver_unique');
            $table->index('expires_at', 'report_versions_expires_idx');
            $table->index(['pdf_state', 'created_at'], 'report_versions_pdf_state_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_versions');
    }
};
