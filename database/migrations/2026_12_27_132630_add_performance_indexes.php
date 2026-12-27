<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_content_items', function (Blueprint $table): void {
            $table->index(['client_id', 'status', 'proposed_at'], 'content_items_client_status_proposed_idx');
            $table->index(['status', 'proposed_at'], 'content_items_status_proposed_idx');
        });

        Schema::table('client_content_publications', function (Blueprint $table): void {
            $table->index(['status', 'insight_checked_at', 'published_at'], 'content_publications_insight_due_idx');
            $table->index(['status', 'platform', 'available_at'], 'content_publications_platform_due_idx');
        });
    }

    public function down(): void
    {
        Schema::table('client_content_items', function (Blueprint $table): void {
            $table->dropIndex('content_items_client_status_proposed_idx');
            $table->dropIndex('content_items_status_proposed_idx');
        });

        Schema::table('client_content_publications', function (Blueprint $table): void {
            $table->dropIndex('content_publications_insight_due_idx');
            $table->dropIndex('content_publications_platform_due_idx');
        });
    }
};
