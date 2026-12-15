<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('video_uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_content_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('uploader_name');
            $table->string('title', 120);
            $table->string('format', 12);
            $table->timestamp('uploaded_at');
            $table->date('wita_date');

            $table->index(['client_id', 'wita_date', 'user_id']);
            $table->index('client_content_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_uploads');
    }
};
