<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_content_publications', function (Blueprint $table): void {
            $table->timestamp('published_at')->nullable();
            $table->timestamp('insight_checked_at')->nullable();
            $table->string('insight_status', 16)->nullable();
            $table->json('insight_snapshot')->nullable();
            $table->index(['status', 'published_at']);
        });

        DB::table('client_content_publications')
            ->where('status', 'published')
            ->update(['published_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('client_content_publications', function (Blueprint $table): void {
            $table->dropIndex(['status', 'published_at']);
            $table->dropColumn(['published_at', 'insight_checked_at', 'insight_status', 'insight_snapshot']);
        });
    }
};
