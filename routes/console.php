<?php

use App\Jobs\ConfirmInstagramPublication;
use App\Jobs\PublishClientContent;
use App\Models\ClientContentPublication;
use App\Models\PublicationTask;
use App\PublicationTaskStatus;
use App\Services\InsightSync;
use App\Services\MetaPublicationException;
use App\Services\QStash\QStashConfiguration;
use App\Services\QStash\QStashEndpoint;
use App\Services\QStash\QStashOutboxDispatcher;
use App\Services\QStash\QStashRecovery;
use App\Services\ScheduleClientContentPublication;
use App\Services\SyncDuePublicationInsights;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('content:reconcile {publication} {--client=} {--apply}', function (ScheduleClientContentPublication $service): int {
    $publication = $this->argument('publication');
    $client = $this->option('client');
    $validId = static fn (mixed $value): bool => (is_int($value) || is_string($value)) && ctype_digit((string) $value);
    if (! $validId($publication) || ($client !== null && ! $validId($client))) {
        $this->error('Provide numeric publication and client IDs.');

        return 1;
    }
    $target = ClientContentPublication::query()->with('contentItem.client.metaConnection')
        ->when($client !== null, fn ($query) => $query->whereRelation('contentItem', 'client_id', $client))
        ->whereKey($publication)->first();
    if (! $target) {
        $this->error('Publication not found.');

        return 1;
    }
    try {
        $this->line($service->reconcile($target, (bool) $this->option('apply')));
    } catch (MetaPublicationException $error) {
        $this->error('Verification failed. No changes made. '.$error->getMessage());

        return 1;
    }

    return 0;
})->purpose('Check one publication without resending it. Only --apply saves confirmed results.');

Artisan::command('content:publish-due', function (): void {
    ClientContentPublication::query()->due()
        ->select(['id', 'client_content_item_id'])
        ->chunkById(100, function ($publications): void {
            foreach ($publications as $publication) {
                PublishClientContent::dispatch($publication->id, $publication->client_content_item_id)
                    ->onQueue(PublishClientContent::QUEUE);
            }
        });
})->purpose('Queue scheduled content whose publication time is due');

Artisan::command('content:confirm-instagram', function (): void {
    ClientContentPublication::query()->instagramConfirmationDue()
        ->select('id')
        ->chunkById(100, function ($publications): void {
            foreach ($publications as $publication) {
                ConfirmInstagramPublication::dispatch($publication->id)->onQueue(PublishClientContent::QUEUE);
            }
        });
})->purpose('Confirm Instagram publications whose send result was uncertain');

Artisan::command('content:sync-insights', function (SyncDuePublicationInsights $sync): void {
    $sync->handle(limit: 5);
})->purpose('Refresh saved Instagram and Facebook publication insights');

Artisan::command('qstash:status', function (QStashOutboxDispatcher $outbox, QStashRecovery $recovery, InsightSync $insights): int {
    $environment = app()->environment();
    $driver = config('services.publish_task_driver');
    $clientIssues = QStashConfiguration::clientIssues();
    $webhookIssues = QStashConfiguration::webhookIssues();
    $issues = array_unique([...QStashConfiguration::activationIssues(), ...$clientIssues, ...$webhookIssues]);
    $this->line('Offline configuration and recorded heartbeats only. Provider connectivity not tested.');
    $this->line('Environment: '.(in_array($environment, ['production', 'local', 'testing'], true) ? $environment : 'unsupported'));
    $this->line('Publication driver: '.(in_array($driver, ['database', 'qstash'], true) ? $driver : 'unsupported'));
    $this->line('Production opt-in: '.(config('services.qstash.production_enabled') === true ? 'on' : 'off'));
    $this->line('QStash enabled flag: '.(config('services.qstash.enabled') === true ? 'on' : 'off'));
    $this->line('Callback: '.(in_array('QSTASH_CALLBACK_URL', $issues, true) ? 'missing or invalid' : 'configured'));
    $this->line('Signing keys: '.(array_diff($webhookIssues, ['QSTASH_CALLBACK_URL']) ? 'missing or invalid' : 'configured'));
    if (config('services.qstash.outbox_enabled') !== true) {
        $issues[] = 'QSTASH_OUTBOX_ENABLED';
    }
    if (config('services.qstash.recovery_enabled') !== true) {
        $issues[] = 'QSTASH_RECOVERY_ENABLED';
    }
    if ($issues) {
        $this->line('Missing, invalid or disabled for QStash publishing: '.implode(', ', $issues));
    }

    $schema = Schema::hasTable('publication_tasks');
    $pending = $schema ? PublicationTask::query()->where('provider', 'qstash')->whereNotNull('publication_id')
        ->whereNotIn('status', PublicationTaskStatus::TERMINAL)->count() : 0;
    $this->line("Non-terminal QStash publication tasks: $pending");
    $migrated = $schema && Schema::hasColumns('client_content_publications', [
        'cancellation_token', 'cancellation_started_at', 'cancellation_confirmed_at',
    ]);
    $this->line('Publication schema: '.($migrated ? 'ready' : 'incomplete'));
    $ready = $outbox->ready() && $migrated;
    $this->line('Publication outbox: '.($ready ? 'configured' : 'disabled or incomplete'));
    $healthy = $ready || ($pending === 0 && $driver === 'database');
    foreach ([QStashEndpoint::Recovery, QStashEndpoint::Insights] as $endpoint) {
        $required = $endpoint === QStashEndpoint::Recovery
            ? $ready || $pending > 0 || config('services.qstash.recovery_enabled')
            : config('services.qstash.insights_enabled');
        if (! $required) {
            $this->line($endpoint->value.': disabled');

            continue;
        }
        $enabled = $endpoint === QStashEndpoint::Recovery ? $ready && $recovery->enabled() : $insights->ready();
        $recent = $enabled && $endpoint->recent();
        $this->line($endpoint->value.': '.(! $enabled ? 'disabled or incomplete' : ($recent ? 'recent callback' : 'no recent callback')));
        $healthy = $healthy && $recent;
    }

    return $healthy ? 0 : 1;
})->purpose('Check QStash ownership and recent recurring callbacks without contacting any provider');

Schedule::command('content:sync-insights')->everyFifteenMinutes()->withoutOverlapping(10);
Schedule::command('content:publish-due')->everyMinute()->withoutOverlapping(5);
Schedule::command('content:confirm-instagram')->everyTwoMinutes()->withoutOverlapping(5);

if (config('services.reports.enabled') && config('services.reports.driver') === 'scheduler') {
    Schedule::command('reports:tick --budget=20')->everyMinute()->withoutOverlapping(5)->runInBackground();
}

// Pembersihan laporan tetap berjalan meski modul dimatikan.
Schedule::command('reports:purge')->daily()->withoutOverlapping(10);

if (app()->isLocal()) {
    Schedule::command('debugbar:clear')->hourly();
}
