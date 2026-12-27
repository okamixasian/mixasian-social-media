<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_content_items', function (Blueprint $table): void {
            $table->timestamp('music_rendered_at')->nullable()->after('music');
        });
    }

    public function down(): void
    {
        Schema::table('client_content_items', function (Blueprint $table): void {
            $table->dropColumn('music_rendered_at');
        });
    }
};
