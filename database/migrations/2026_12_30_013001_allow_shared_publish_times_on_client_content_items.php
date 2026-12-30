<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_content_items', function (Blueprint $table): void {
            $table->index(['client_id', 'proposed_at']);
            $table->dropUnique(['client_id', 'proposed_at']);
        });
    }

    public function down(): void
    {
        Schema::table('client_content_items', function (Blueprint $table): void {
            // Restore uniqueness first so a conflicting rollback leaves the lookup index in place.
            $table->unique(['client_id', 'proposed_at']);
            $table->dropIndex(['client_id', 'proposed_at']);
        });
    }
};
