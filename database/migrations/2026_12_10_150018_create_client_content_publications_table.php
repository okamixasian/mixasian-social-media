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
        Schema::create('client_content_publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_content_item_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 12);
            $table->string('account_id', 32);
            $table->string('status', 16);
            $table->timestamp('available_at');
            $table->timestamp('started_at')->nullable();
            $table->json('remote_ids')->nullable();
            $table->string('post_id', 80)->nullable();
            $table->string('error')->nullable();
            $table->timestamps();
            $table->unique(['client_content_item_id', 'platform'], 'content_publications_item_platform_unique');
            $table->index(['status', 'available_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_content_publications');
    }
};
