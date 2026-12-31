<?php

namespace App\Services\Reports;

final class ReportConfig
{
    public static function enabled(): bool
    {
        return config('services.reports.enabled') === true;
    }

    public static function aiEnabled(): bool
    {
        return config('services.reports.ai_enabled') === true;
    }

    public static function driver(): string
    {
        $driver = strtolower(trim((string) config('services.reports.driver', 'scheduler')));

        return in_array($driver, ['scheduler', 'http'], true) ? $driver : 'scheduler';
    }

    public static function disk(): string
    {
        $disk = trim((string) config('services.reports.disk', 'reports'));

        return $disk !== '' ? $disk : 'reports';
    }

    public static function budgetSeconds(): int
    {
        return max(1, (int) config('services.reports.budget_seconds', 20));
    }

    public static function metaTimeoutSeconds(): int
    {
        return max(1, (int) config('services.reports.meta_timeout_seconds', 8));
    }

    public static function aiTimeoutSeconds(): int
    {
        return max(1, (int) config('services.reports.ai_timeout_seconds', 15));
    }

    public static function aiProvider(): string
    {
        $provider = strtolower(trim((string) config('services.reports.ai_provider', 'openai')));

        return $provider !== '' ? $provider : 'openai';
    }

    public static function aiBaseUrl(): string
    {
        $url = rtrim(trim((string) config('services.reports.ai_base_url', 'https://api.openai.com/v1')), '/');

        return $url !== '' ? $url : 'https://api.openai.com/v1';
    }

    public static function aiModel(): string
    {
        return trim((string) config('services.reports.ai_model', 'gpt-5.4-mini'));
    }

    public static function aiApiKey(): ?string
    {
        $key = config('services.reports.ai_api_key');

        return is_string($key) && trim($key) !== '' ? trim($key) : null;
    }

    /**
     * Memeriksa apakah modul laporan aktif untuk klien tertentu.
     * Semua klien diizinkan selama REPORTS_ENABLED=true (pembatasan per user tetap diatur oleh ReportPolicy).
     */
    public static function allowsClient(int $clientId): bool
    {
        return self::enabled() && $clientId > 0;
    }
}
