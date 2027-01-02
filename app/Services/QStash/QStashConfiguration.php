<?php

namespace App\Services\QStash;

use Illuminate\Http\Request;

final class QStashConfiguration
{
    private const API_URLS = [
        'https://qstash.upstash.io',
        'https://qstash-eu-central-1.upstash.io',
        'https://qstash-us-east-1.upstash.io',
    ];

    /** Evaluated during provider registration as well as at each delivery boundary. */
    public static function enabled(): bool
    {
        return self::activationIssues() === []
            && (! app()->isProduction() || (self::clientIssues() === [] && self::webhookIssues() === []));
    }

    public static function accepts(Request $request, QStashEndpoint $endpoint): bool
    {
        if (! self::enabled()) {
            return false;
        }

        if (! app()->isProduction()) {
            return true;
        }

        return ($endpoint !== QStashEndpoint::Tasks || config('services.qstash.outbox_enabled') === true)
            && $request->getUri() === $endpoint->destination();
    }

    /** @return list<string> */
    public static function activationIssues(): array
    {
        $issues = [];
        if (config('services.publish_task_driver') !== 'qstash') {
            $issues[] = 'PUBLISH_TASK_DRIVER';
        }
        if (config('services.qstash.enabled') !== true) {
            $issues[] = 'QSTASH_ENABLED';
        }
        if (app()->environment(['local', 'testing'])) {
            return $issues;
        }
        if (! app()->isProduction()) {
            $issues[] = 'APP_ENV';

            return $issues;
        }
        if (config('services.qstash.production_enabled') !== true) {
            $issues[] = 'QSTASH_PRODUCTION_ENABLED';
        }
        if (config('app.debug') !== false) {
            $issues[] = 'APP_DEBUG';
        }

        return $issues;
    }

    /** @return list<string> */
    public static function clientIssues(): array
    {
        $issues = [];
        $url = config('services.qstash.url');
        $token = config('services.qstash.token');
        $callback = config('services.qstash.callback_url');
        if (! is_string($url) || ! in_array(rtrim($url, '/'), self::API_URLS, true)) {
            $issues[] = 'QSTASH_URL';
        }
        if (! is_string($token) || ! preg_match('/\A[!-~]+\z/', $token)) {
            $issues[] = 'QSTASH_TOKEN';
        }
        if (! is_string($callback) || ! self::validDestination($callback)) {
            $issues[] = 'QSTASH_CALLBACK_URL';
        }
        foreach (['max_delay_days', 'connect_timeout', 'request_timeout'] as $key) {
            $value = config('services.qstash.'.$key);
            if (! is_int($value) || $value < 1) {
                $issues[] = 'QSTASH_'.strtoupper($key);
            }
        }

        return $issues;
    }

    /** @return list<string> */
    public static function webhookIssues(): array
    {
        $issues = [];
        $callback = config('services.qstash.callback_url');
        if (! is_string($callback) || ! filter_var($callback, FILTER_VALIDATE_URL)
            || ! preg_match('~\Ahttps://([a-zA-Z0-9.-]+\.[a-zA-Z]{2,})(?:/[a-zA-Z0-9._-]+)*/api/qstash/tasks\z~', $callback, $matches)
            || preg_match('~/\.{1,2}/~', $callback)
            || preg_match('/\.(localhost|local|internal|upstash\.io)$/i', $matches[1])) {
            $issues[] = 'QSTASH_CALLBACK_URL';
        }

        foreach (['current_signing_key', 'next_signing_key'] as $name) {
            $key = config('services.qstash.'.$name);
            if (! is_string($key) || ! preg_match('/\A[!-~]{32,}\z/', $key)
                || in_array($key, [config('services.qstash.token'), config('app.key')], true)
                || (app()->isProduction() && $name === 'next_signing_key' && $key === config('services.qstash.current_signing_key'))) {
                $issues[] = 'QSTASH_'.strtoupper($name);
            }
        }

        return $issues;
    }

    private static function validDestination(string $url): bool
    {
        if (! filter_var($url, FILTER_VALIDATE_URL)
            || ! preg_match('~\Ahttps://([a-zA-Z0-9.-]+\.[a-zA-Z]{2,})(?:/[a-zA-Z0-9._-]+)*/?\z~', $url, $matches)
            || preg_match('~/\.{1,2}(/|$)~', $url)) {
            return false;
        }

        return ! preg_match('/\.(localhost|local|internal|upstash\.io)$/i', $matches[1]);
    }
}
