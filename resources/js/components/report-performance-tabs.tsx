import {
    ExternalLink,
    FileText,
    Film,
    Image as ImageIcon,
    Layers,
    Megaphone,
    TrendingDown,
    TrendingUp,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type {
    ReportEvidence,
    ReportFormatStat,
    ReportMetricFact,
    ReportPlatform,
    ReportRankedItem,
} from '@/types/report';

const numberFormatter = new Intl.NumberFormat('id-ID', {
    maximumFractionDigits: 1,
});

const compactFormatter = new Intl.NumberFormat('id-ID', {
    notation: 'compact',
    maximumFractionDigits: 1,
});

function formatValue(value: number | null, compact = false): string {
    if (value === null) {
        return 'N/A';
    }
    return compact
        ? compactFormatter.format(value)
        : numberFormatter.format(value);
}

function formatDateLabel(raw: string): string {
    const parsed = new Date(raw);
    if (Number.isNaN(parsed.getTime())) {
        return raw;
    }
    return parsed.toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        timeZone: 'Asia/Makassar',
    });
}

function FormatIcon({ format }: { format: string }) {
    switch (format) {
        case 'reel':
        case 'video':
            return <Film className="size-4" />;
        case 'carousel':
            return <Layers className="size-4" />;
        case 'photo':
            return <ImageIcon className="size-4" />;
        default:
            return <FileText className="size-4" />;
    }
}

function ChangeIndicator({ metric }: { metric: ReportMetricFact }) {
    if (metric.change_direction === 'na' || metric.change_percent === null) {
        return (
            <span className="text-xs text-muted-foreground">
                N/A
            </span>
        );
    }

    const isUp = metric.change_direction === 'up';
    const isDown = metric.change_direction === 'down';
    const sign = metric.change_percent > 0 ? '+' : '';

    return (
        <span
            className={`inline-flex items-center gap-1 text-xs font-medium ${
                isUp
                    ? 'text-emerald-500'
                    : isDown
                      ? 'text-rose-500'
                      : 'text-muted-foreground'
            }`}
        >
            {isUp && <TrendingUp className="size-3.5" />}
            {isDown && <TrendingDown className="size-3.5" />}
            {sign}
            {numberFormatter.format(metric.change_percent)}%
        </span>
    );
}

function PlatformInsightCard({
    platform,
    title,
    metrics,
    formats,
    reason,
}: {
    platform: ReportPlatform;
    title: string;
    metrics: ReportMetricFact[];
    formats: ReportFormatStat[];
    reason?: string | null;
}) {
    const accent =
        platform === 'instagram'
            ? 'text-pink-500 border-pink-500/30'
            : 'text-blue-400 border-blue-500/30';

    return (
        <Card className="rounded-xl">
            <CardHeader className="pb-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle className="flex items-center gap-2 text-lg">
                        <span
                            className={`inline-flex size-7 items-center justify-center rounded-full border text-xs font-semibold ${accent}`}
                        >
                            {platform === 'instagram' ? 'IG' : 'FB'}
                        </span>
                        {title}
                    </CardTitle>
                    {reason && (
                        <Badge variant="outline" className="text-xs">
                            {reason}
                        </Badge>
                    )}
                </div>
            </CardHeader>
            <CardContent className="grid gap-4">
                {metrics.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Belum ada metrik yang tersedia untuk platform ini.
                    </p>
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {metrics.map((metric) => (
                            <div
                                key={metric.id}
                                className="rounded-lg border bg-background/40 p-4"
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <p className="text-xs font-medium text-muted-foreground">
                                        {metric.label}
                                    </p>
                                    <ChangeIndicator metric={metric} />
                                </div>
                                <p className="mt-2 text-2xl font-bold tracking-tight tabular-nums">
                                    {formatValue(metric.value, true)}
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Sebelumnya:{' '}
                                    <span className="tabular-nums">
                                        {formatValue(metric.previous_value)}
                                    </span>
                                    {metric.sample !== null &&
                                    metric.sample !== undefined
                                        ? ` · Sampel ${metric.sample}`
                                        : ''}
                                </p>
                            </div>
                        ))}
                    </div>
                )}

                {formats.length > 0 && (
                    <div className="rounded-lg border bg-background/30 p-3">
                        <p className="mb-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                            Ringkasan Format Konten
                        </p>
                        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                            {formats.map((format) => (
                                <div
                                    key={format.format}
                                    className="flex items-center justify-between rounded-md border bg-card px-3 py-2 text-sm"
                                >
                                    <span className="flex items-center gap-2">
                                        <FormatIcon format={format.format} />
                                        {format.label}
                                    </span>
                                    <span className="font-semibold tabular-nums">
                                        {format.count}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

export function AccountPerformanceTab({
    evidence,
}: {
    evidence: ReportEvidence;
}) {
    const fbSource = evidence.sources?.find((s) => s.platform === 'facebook');
    const igSource = evidence.sources?.find((s) => s.platform === 'instagram');

    return (
        <div className="grid gap-5">
            <PlatformInsightCard
                platform="facebook"
                title="Facebook Insight"
                metrics={evidence.metrics?.facebook ?? []}
                formats={evidence.formats?.facebook ?? []}
                reason={fbSource?.reason}
            />
            <PlatformInsightCard
                platform="instagram"
                title="Instagram Insight"
                metrics={evidence.metrics?.instagram ?? []}
                formats={evidence.formats?.instagram ?? []}
                reason={igSource?.reason}
            />
            {evidence.stories && (
                <Card className="rounded-xl">
                    <CardHeader className="pb-2">
                        <CardTitle className="text-base">
                            Ringkasan Story (Instagram)
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-wrap gap-6 text-sm">
                        <div>
                            <p className="text-xs text-muted-foreground">
                                Jumlah Story
                            </p>
                            <p className="text-xl font-bold tabular-nums">
                                {evidence.stories.count}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">
                                Total Tayangan
                            </p>
                            <p className="text-xl font-bold tabular-nums">
                                {formatValue(evidence.stories.total_views)}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">
                                Rata-rata / Story
                            </p>
                            <p className="text-xl font-bold tabular-nums">
                                {formatValue(evidence.stories.average_views)}
                            </p>
                        </div>
                    </CardContent>
                </Card>
            )}
        </div>
    );
}

function OrganicTop3Grid({
    title,
    items,
    reason,
}: {
    title: string;
    items: ReportRankedItem[];
    reason?: string | null;
}) {
    return (
        <section className="grid gap-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-bold tracking-tight">{title}</h2>
                {reason && (
                    <span className="text-xs text-muted-foreground">
                        {reason}
                    </span>
                )}
            </div>
            {items.length === 0 ? (
                <Card className="rounded-xl">
                    <CardContent className="py-8 text-center text-sm text-muted-foreground">
                        {reason ??
                            'Belum ada konten organik yang memenuhi syarat peringkat.'}
                    </CardContent>
                </Card>
            ) : (
                <div className="grid gap-4 md:grid-cols-3">
                    {items.map((item, idx) => (
                        <Card
                            key={`${item.platform}-${item.external_id}`}
                            className="flex flex-col rounded-xl"
                        >
                            <CardContent className="flex flex-1 flex-col gap-3 p-4">
                                <div className="flex items-start justify-between gap-2">
                                    <div className="flex items-center gap-2.5">
                                        <span className="inline-flex size-9 items-center justify-center rounded-lg border border-primary/30 bg-primary/10 text-primary">
                                            <FormatIcon format={item.format} />
                                        </span>
                                        <div>
                                            <p className="text-lg leading-none font-bold text-primary">
                                                #{idx + 1}
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground capitalize">
                                                {item.format} ·{' '}
                                                {formatDateLabel(
                                                    item.published_at,
                                                )}
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                <p className="line-clamp-2 min-h-10 text-sm font-semibold">
                                    {item.excerpt || 'Tanpa keterangan teks'}
                                </p>

                                <div className="rounded-lg border bg-background/50 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        Views
                                    </p>
                                    <p className="text-2xl font-bold tracking-tight tabular-nums">
                                        {formatValue(item.value)}
                                    </p>
                                </div>

                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="mt-auto w-full rounded-full"
                                    asChild
                                >
                                    <a
                                        href={item.permalink}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >
                                        <ExternalLink className="size-3.5" />
                                        Open Original Link
                                    </a>
                                </Button>
                            </CardContent>
                        </Card>
                    ))}
                </div>
            )}
        </section>
    );
}

export function ContentPerformanceTab({
    evidence,
}: {
    evidence: ReportEvidence;
}) {
    const igOrganic = evidence.ranking?.organic?.instagram ?? [];
    const fbOrganic = evidence.ranking?.organic?.facebook ?? [];
    const adsItems = [
        ...(evidence.ranking?.ads?.instagram ?? []),
        ...(evidence.ranking?.ads?.facebook ?? []),
    ];

    return (
        <div className="grid gap-6">
            <OrganicTop3Grid
                title="Top 3 Organic Instagram"
                items={igOrganic}
                reason={evidence.ranking?.reasons?.['organic.instagram']}
            />
            <OrganicTop3Grid
                title="Top 3 Organic Facebook"
                items={fbOrganic}
                reason={evidence.ranking?.reasons?.['organic.facebook']}
            />

            <Card className="rounded-xl">
                <CardHeader className="pb-3">
                    <CardTitle className="flex items-center gap-2 text-lg">
                        <Megaphone className="size-5 text-primary" />
                        Top 3 Ads Performance
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    {adsItems.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {evidence.ranking?.reasons?.['ads.instagram'] ??
                                evidence.ranking?.reasons?.['ads.facebook'] ??
                                'Data tayangan berbayar (Ads) belum tersedia dari Meta API.'}
                        </p>
                    ) : (
                        <div className="divide-y">
                            {adsItems.slice(0, 3).map((ad) => (
                                <div
                                    key={`${ad.platform}-${ad.external_id}`}
                                    className="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-medium">
                                            {ad.excerpt || ad.external_id}
                                        </p>
                                        <p className="text-xs text-muted-foreground capitalize">
                                            {ad.platform} ·{' '}
                                            {formatDateLabel(ad.published_at)}
                                        </p>
                                    </div>
                                    <div className="text-right">
                                        <p className="text-lg font-bold tabular-nums">
                                            {formatValue(ad.value, true)}
                                        </p>
                                        <p className="text-[11px] text-muted-foreground">
                                            Views
                                        </p>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </CardContent>
            </Card>
        </div>
    );
}

export function RecommendationsTab({
    draft,
    clientName,
}: {
    draft: Record<string, unknown> | null;
    clientName: string;
}) {
    const summary =
        typeof draft?.summary === 'string' ? draft.summary.trim() : '';
    const error = typeof draft?.error === 'string' ? draft.error.trim() : '';

    return (
        <Card className="rounded-xl">
            <CardHeader className="border-b pb-4">
                <p className="text-xs font-semibold tracking-widest text-primary uppercase">
                    Summary
                </p>
                <CardTitle className="text-2xl font-extrabold tracking-tight uppercase">
                    Next Campaign
                </CardTitle>
                <p className="text-sm text-muted-foreground">
                    Ringkasan rekomendasi untuk {clientName}.
                </p>
            </CardHeader>
            <CardContent className="pt-5">
                {summary !== '' ? (
                    <div className="space-y-3 text-sm leading-relaxed whitespace-pre-line">
                        {summary}
                    </div>
                ) : (
                    <div className="rounded-lg border border-dashed p-6 text-sm text-muted-foreground">
                        {error !== ''
                            ? error
                            : 'Ringkasan narasi belum tersedia. Aktifkan AI atau tambahkan narasi secara manual.'}
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
