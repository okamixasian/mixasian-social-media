<?php

use App\Http\Controllers\ClearClientContentController;
use App\Http\Controllers\ClientBulkScheduleController;
use App\Http\Controllers\ClientContentController;
use App\Http\Controllers\ClientContentPublicationController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientMetaController;
use App\Http\Controllers\ClientScheduleShareController;
use App\Http\Controllers\ClientWorkspaceController;
use App\Http\Controllers\CronController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeployController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReportFileController;
use App\Http\Controllers\ReportRunController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\UploadActivityController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\NewPasswordController;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;

Route::get('/', HomeController::class)->name('home');

Route::get('privacy-policy', [LegalController::class, 'privacyPolicy'])
    ->name('legal.privacy');
Route::get('terms-of-service', [LegalController::class, 'termsOfService'])
    ->name('legal.terms');
Route::get('data-deletion', [LegalController::class, 'dataDeletion'])
    ->name('legal.data-deletion');

Route::get('/_deploy/{command}', DeployController::class)
    ->withoutMiddleware('web');

Route::get('/_cron/health', [CronController::class, 'health'])
    ->withoutMiddleware('web')->name('cron.health');

Route::post('/_cron/pending-renders', [CronController::class, 'pendingRenders'])
    ->withoutMiddleware('web')->name('cron.pending-renders');

Route::post('/_cron/run', [CronController::class, 'run'])
    ->withoutMiddleware('web')->name('cron.run');

Route::post('/_cron/reports', [CronController::class, 'reports'])
    ->withoutMiddleware('web')->name('cron.reports');

Route::get('publication-media/{contentItem}/{asset}', [ClientContentController::class, 'publicationMedia'])
    ->whereNumber('contentItem')->where('asset', 'cover|[0-9]')->middleware('signed:relative')->name('content.publication-media');

Route::prefix('schedule/shared/{client}/{token}')->name('schedule.shared.')
    ->where(['client' => '[0-9]+', 'token' => '[A-Za-z0-9]{64}'])->group(function () {
        Route::get('/', [ClientScheduleShareController::class, 'show'])->middleware('throttle:90,1')->name('show');
        Route::get('media/{item}/{asset}', [ClientScheduleShareController::class, 'media'])
            ->whereNumber('item')->where('asset', 'cover|[0-9]')->name('media');
    });

Route::middleware('auth')->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::resource('clients', ClientController::class)->only('index');
    Route::get('schedule', ScheduleController::class)->name('schedule');
    Route::get('upload-activity', UploadActivityController::class)->name('upload-activity');
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');

    Route::prefix('clients/{client}')->name('clients.')->middleware('can:view-client,client')->scopeBindings()->group(function () {
        Route::get('/', [ClientWorkspaceController::class, 'show'])->name('show');
        Route::middleware('can:share-client-schedule')->group(function () {
            Route::get('schedule-share', [ClientScheduleShareController::class, 'index'])->name('schedule-share.index');
            Route::post('schedule-share', [ClientScheduleShareController::class, 'store'])->name('schedule-share.store');
            Route::delete('schedule-share', [ClientScheduleShareController::class, 'destroy'])->name('schedule-share.destroy');
        });

        Route::middleware('can:manage-workspace')->group(function () {
            Route::get('content/clear-preview', [ClearClientContentController::class, 'preview'])->name('content.clearPreview');
            Route::delete('content', [ClearClientContentController::class, 'destroy'])->name('content.clear');
        });
        Route::get('bulk-schedule', [ClientBulkScheduleController::class, 'create'])->name('bulk-schedule.create');
        Route::post('bulk-schedule/draft', [ClientBulkScheduleController::class, 'saveDraft'])->name('bulk-schedule.saveDraft');
        Route::delete('bulk-schedule/draft', [ClientBulkScheduleController::class, 'destroyDraft'])->name('bulk-schedule.destroyDraft');
        Route::get('bulk-schedule/draft/media/{asset}', [ClientBulkScheduleController::class, 'media'])->whereUuid('asset')->name('bulk-schedule.media');
        Route::post('bulk-schedule/presign', [ClientContentController::class, 'presignMedia'])
            ->middleware('throttle:90,1')->name('bulk-schedule.presign');
        Route::delete('bulk-schedule/uploads', [ClientBulkScheduleController::class, 'release'])
            ->middleware('throttle:30,1')->name('bulk-schedule.release');
        Route::post('bulk-schedule', [ClientBulkScheduleController::class, 'store'])->name('bulk-schedule.store');
        Route::post('media/presign', [ClientContentController::class, 'presignMedia'])
            ->middleware('throttle:30,1')
            ->name('media.presign');
        Route::post('content', [ClientContentController::class, 'store'])->name('content.store');
        Route::patch('content/{contentItem}', [ClientContentController::class, 'update'])->name('content.update');
        Route::put('content/{contentItem}/schedule', [ClientContentController::class, 'schedule'])->name('content.schedule');
        Route::post('content/{contentItem}/publication', [ClientContentPublicationController::class, 'store'])->name('content.publication.store');
        Route::post('content/{contentItem}/publication/{publication}/refresh', [ClientContentPublicationController::class, 'refresh'])
            ->middleware('throttle:30,1')->name('content.publication.refresh');
        Route::delete('content/{contentItem}/publication', [ClientContentPublicationController::class, 'destroy'])->name('content.publication.destroy');
        Route::delete('content/{contentItem}', [ClientContentController::class, 'destroy'])
            ->middleware('can:manage-workspace')->name('content.destroy');
        Route::get('content/{contentItem}/media/{asset}', [ClientContentController::class, 'media'])
            ->where('asset', 'cover|music|[0-9]')->name('content.media');

        Route::get('reports', [ReportController::class, 'indexForClient'])->name('reports.index');
        Route::post('reports', [ReportRunController::class, 'store'])
            ->middleware('throttle:30,1')->name('reports.store');
        Route::get('reports/runs/{run}', [ReportRunController::class, 'show'])
            ->whereNumber('run')->withoutScopedBindings()->name('reports.runs.show');

        Route::prefix('reports/{report}/versions/{version}')->name('reports.versions.')
            ->whereNumber(['report', 'version'])->withoutScopedBindings()->group(function () {
                Route::post('preview', [ReportFileController::class, 'preview'])->name('preview');
                Route::get('preview/{previewId}', [ReportFileController::class, 'inline'])
                    ->whereUuid('previewId')->name('inline');
                Route::post('preview/{previewId}/complete', [ReportFileController::class, 'complete'])
                    ->whereUuid('previewId')->name('complete');
                Route::post('download', [ReportFileController::class, 'download'])->name('download');
            });
    });

    Route::middleware('can:manage-workspace')->group(function () {
        Route::resource('clients', ClientController::class)->only(['update', 'destroy']);
        Route::patch('clients/{client}/status', [ClientWorkspaceController::class, 'updateStatus'])->name('clients.status.update');
        Route::get('meta/callback', [ClientMetaController::class, 'callback'])
            ->name('clients.meta.callback')
            ->middleware('throttle:12,1')->block(90, 10);

        Route::prefix('clients/meta/add')->name('clients.meta.add.')->group(function () {
            Route::post('connect', [ClientMetaController::class, 'startAdd'])->name('start')->middleware('throttle:12,1')->block();
            Route::get('/', [ClientMetaController::class, 'showAdd'])->name('show');
            Route::post('/', [ClientMetaController::class, 'storeAdd'])->name('store')->middleware('throttle:12,1')->block(30, 10);
        });

        Route::prefix('clients/{client}/meta')->name('clients.meta.')->group(function () {
            Route::get('/', [ClientMetaController::class, 'show'])->name('show');
            Route::post('connect', [ClientMetaController::class, 'start'])->name('start')->middleware('throttle:12,1')->block();
            Route::post('/', [ClientMetaController::class, 'store'])->name('store')->middleware('throttle:12,1')->block(30, 10);
            Route::post('check', [ClientMetaController::class, 'check'])->name('check')->middleware('throttle:12,1');
            Route::delete('/', [ClientMetaController::class, 'destroy'])->name('destroy')->block();
        });

        Route::resource('users', UserController::class)->only(['index', 'store']);
        Route::put('users/{user}/clients', [UserController::class, 'updateClients'])->name('users.clients.update');
    });
});

require __DIR__.'/settings.php';

Route::middleware(['guest:'.config('fortify.guard'), 'throttle:password-reset'])->group(function () {
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');
    Route::post('reset-password', [NewPasswordController::class, 'store'])->name('password.update');
});
