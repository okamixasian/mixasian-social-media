<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publication_tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('publication_id')->nullable();
            $table->string('action', 40);
            $table->string('provider', 24)->default('qstash');
            $table->string('provider_message_id')->nullable();
            $table->boolean('deduplicated')->nullable();
            $table->unsignedInteger('version');
            $table->string('logical_key', 96)->unique();
            $table->string('status', 32)->default('pending');
            $table->dateTime('scheduled_at');
            $table->dateTime('available_at')->nullable();
            $table->unsignedInteger('registration_attempts')->default(0);
            $table->unsignedInteger('execution_attempts')->default(0);
            $table->dateTime('registered_at')->nullable();
            $table->dateTime('locked_until')->nullable();
            $table->uuid('lock_token')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('last_error')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_message_id'], 'publication_tasks_provider_message_unique');
            $table->index(['publication_id', 'version', 'status'], 'publication_tasks_revision');
            $table->index(['status', 'available_at']);
            $table->index(['status', 'locked_until']);
            $table->foreign('publication_id')->references('id')->on('client_content_publications')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_tasks');
    }
};
