<?php

use App\Http\Controllers\ClearClientContentController;
use App\Http\Controllers\ClientContentController;
use App\Http\Controllers\ClientContentPublicationController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientMetaController;
use App\Http\Controllers\ClientTestContentController;
use App\Http\Controllers\ClientWorkspaceController;
use App\Http\Controllers\CronController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\UploadActivityController;
use App\Http\Controllers\UserController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Http\Controllers\NewPasswordController;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;

Route::get('/', fn (Request $request): RedirectResponse => to_route(
    $request->user() ? 'dashboard' : 'login',
))->name('home');

Route::get('privacy-policy', fn (): Response => Inertia::render('legal/privacy-policy'))
    ->name('legal.privacy');
Route::get('terms-of-service', fn (): Response => Inertia::render('legal/terms-of-service'))
    ->name('legal.terms');
Route::get('data-deletion', fn (): Response => Inertia::render('legal/data-deletion'))
    ->name('legal.data-deletion');

Route::get('/_deploy/{command}', function (Request $request, string $command) {
    $token = config('app.deploy_token');
    $providedToken = $request->query('token');

    // Tolak akses jika token kosong, bukan string, atau tidak cocok
    if (! is_string($token) || $token === '' || ! is_string($providedToken) || ! hash_equals($token, $providedToken)) {
        abort(403, 'Akses ditolak.');
    }

    // Daftar perintah yang diizinkan (whitelist)
    $allowedCommands = [
        'migrate' => ['migrate', []],
        // 'storage-link' => ['storage:link', []],
        'clear' => ['optimize:clear', []],
        'optimize' => ['optimize', []],
    ];

    if (! array_key_exists($command, $allowedCommands)) {
        abort(404, 'Perintah tidak dikenali.');
    }

    [$artisanCmd, $params] = $allowedCommands[$command];
    Artisan::call($artisanCmd, $params);

    return response('<pre>'.e(Artisan::output()).'</pre>', 200);
})->withoutMiddleware('web');

Route::get('/_cron/health', [CronController::class, 'health'])
    ->withoutMiddleware('web')->name('cron.health');

Route::post('/_cron/pending-renders', [CronController::class, 'pendingRenders'])
    ->withoutMiddleware('web')->name('cron.pending-renders');

Route::post('/_cron/run', [CronController::class, 'run'])
    ->withoutMiddleware('web')->name('cron.run');

Route::get('publication-media/{contentItem}/{asset}', [ClientContentController::class, 'publicationMedia'])
    ->whereNumber('contentItem')->where('asset', 'cover|[0-9]')->middleware('signed:relative')->name('content.publication-media');

Route::middleware('auth')->group(function () {
    Route::get('dashboard', fn (): Response => Inertia::render('dashboard', [
        'today' => now('Asia/Makassar')->format('l d-m-Y'),
    ]))->name('dashboard');

    Route::resource('clients', ClientController::class)->only('index');
    Route::get('schedule', ScheduleController::class)->name('schedule');
    Route::get('upload-activity', UploadActivityController::class)->name('upload-activity');

    Route::prefix('clients/{client}')->name('clients.')->middleware('can:view-client,client')->scopeBindings()->group(function () {
        Route::get('/', [ClientWorkspaceController::class, 'show'])->name('show');
        Route::prefix('test-content')->name('test-content.')->middleware('can:generate-test-content')->group(function () {
            Route::get('preview', [ClientTestContentController::class, 'preview'])->name('preview');
            Route::post('/', [ClientTestContentController::class, 'store'])->name('store');
        });
        Route::middleware('can:manage-workspace')->group(function () {
            Route::get('content/clear-preview', [ClearClientContentController::class, 'preview'])->name('content.clearPreview');
            Route::delete('content', [ClearClientContentController::class, 'destroy'])->name('content.clear');
        });
        Route::post('media/presign', [ClientContentController::class, 'presignMedia'])
            ->middleware('throttle:30,1')
            ->name('media.presign');
        Route::post('content', [ClientContentController::class, 'store'])->name('content.store');
        Route::patch('content/{contentItem}', [ClientContentController::class, 'update'])->name('content.update');
        Route::put('content/{contentItem}/schedule', [ClientContentController::class, 'schedule'])->name('content.schedule');
        Route::post('content/{contentItem}/publication', [ClientContentPublicationController::class, 'store'])->name('content.publication.store');
        Route::delete('content/{contentItem}/publication', [ClientContentPublicationController::class, 'destroy'])->name('content.publication.destroy');
        Route::delete('content/{contentItem}', [ClientContentController::class, 'destroy'])
            ->middleware('can:manage-workspace')->name('content.destroy');
        Route::get('content/{contentItem}/media/{asset}', [ClientContentController::class, 'media'])
            ->where('asset', 'cover|music|[0-9]')->name('content.media');
    });

    Route::middleware('can:manage-workspace')->group(function () {
        Route::resource('clients', ClientController::class)->only(['update', 'destroy']);
        Route::put('clients/{client}/weekly-schedule', [ClientWorkspaceController::class, 'updateSchedule'])->name('clients.weekly-schedule.update');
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
