<?php

namespace App\Services\QStash;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

enum QStashEndpoint: string
{
    case Tasks = 'tasks';
    case Recovery = 'recovery';
    case Insights = 'insights';

    public function destination(): string
    {
        return substr(config('services.qstash.callback_url'), 0, -strlen(self::Tasks->value)).$this->value;
    }

    public function markHealthy(): void
    {
        Cache::put($this->heartbeat(), true, now()->addMinutes(15));
    }

    public function recent(): bool
    {
        return Cache::has($this->heartbeat());
    }

    public function warnIfMissing(): void
    {
        if (! $this->recent() && Cache::add($this->heartbeat().':warned', true, 900)) {
            Log::warning('No successful QStash callback in the last 15 minutes. Check the recurring schedule.', [
                'endpoint' => $this->value,
            ]);
        }
    }

    private function heartbeat(): string
    {
        return 'qstash:heartbeat:'.$this->value.':'.hash('sha256', (string) config('services.qstash.callback_url'));
    }
}
