<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedInteger('last_version_no')->default(0);
            $table->unsignedInteger('latest_version_no')->nullable();
            $table->timestamps();

            $table->unique(['client_id', 'start_date', 'end_date'], 'reports_client_period_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
