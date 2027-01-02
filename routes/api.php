<?php

use App\Http\Controllers\QStashInsightsController;
use App\Http\Controllers\QStashRecoveryController;
use App\Http\Controllers\QStashWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('qstash/tasks', QStashWebhookController::class)->name('qstash.tasks.receive');
Route::post('qstash/recovery', QStashRecoveryController::class)->name('qstash.recovery');
Route::post('qstash/insights', QStashInsightsController::class)->name('qstash.insights');
