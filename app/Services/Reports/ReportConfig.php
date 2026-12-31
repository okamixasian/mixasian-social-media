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

    public static function aiModel(): string
    {
        return trim((string) config('services.reports.ai_model', 'gpt-5.4-mini'));
    }

    /**
     * Mem-parsing daftar ID klien pilot dari REPORTS_CLIENT_IDS.
     * Daftar kosong, wildcard (*), nol, angka negatif, atau format tidak sah menutup akses seluruh klien.
     *
     * @return list<int>
     */
    public static function allowedClientIds(): array
    {
        $raw = config('services.reports.client_ids', '');

        if (! is_string($raw)) {
            return [];
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return [];
        }

        $ids = [];
        foreach (explode(',', $trimmed) as $part) {
            $token = trim($part);
            if ($token === '' || ! ctype_digit($token)) {
                return [];
            }

            $id = (int) $token;
            if ($id <= 0) {
                return [];
            }

            $ids[$id] = $id;
        }

        return array_values($ids);
    }

    public static function allowsClient(int $clientId): bool
    {
        if (! self::enabled() || $clientId <= 0) {
            return false;
        }

        return in_array($clientId, self::allowedClientIds(), true);
    }
}
