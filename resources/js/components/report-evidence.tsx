import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRowHeader,
} from '@/components/ui/table';
import type {
    ReportEvidence,
    ReportMetricFact,
    ReportPlatform,
    ReportRankedItem,
} from '@/types/report';

const idNumberFormatter = new Intl.NumberFormat('id-ID', {
    maximumFractionDigits: 1,
});

function formatMetricValue(value: number | null, unit: 'count' | 'percent') {
    if (value === null) return 'N/A';
    return unit === 'percent'
        ? `${idNumberFormatter.format(value)}%`
        : idNumberFormatter.format(value);
}

function formatChange(metric: ReportMetricFact) {
    if (metric.change_direction === 'na' || metric.change_percent === null) {
        return `N/A${metric.reason ? ` (${metric.reason})` : ''}`;
    }

    const sign = metric.change_percent > 0 ? '+' : '';
    const arrow =
        metric.change_direction === 'up'
            ? 'Naik'
            : metric.change_direction === 'down'
              ? 'Turun'
              : 'Stabil';

    return `${arrow} ${sign}${idNumberFormatter.format(metric.change_percent)}%`;
}

function RankingList({
    title,
    items,
    reason,
}: {
    title: string;
    items: ReportRankedItem[];
    reason?: string | null;
}) {
    return (
        <div className="grid gap-2">
            <h4 className="text-sm font-semibold">{title}</h4>
            {items.length === 0 ? (
                <p className="text-xs text-muted-foreground">
                    {reason ?? 'Belum ada kandidat yang memenuhi syarat.'}
                </p>
            ) : (
                <ol className="grid gap-2 text-sm">
                    {items.map((item, index) => (
                        <li
                            key={`${item.platform}-${item.external_id}`}
                            className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-3"
                        >
                            <div className="min-w-0 flex-1">
                                <p className="font-medium">
                                    #{index + 1} · {item.format} ·{' '}
                                    {item.excerpt || 'Tanpa cuplikan'}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Terbit: {item.published_at}
                                    {item.measured_at
                                        ? ` · Diukur: ${item.measured_at}`
                                        : ''}
                                </p>
                            </div>
                            <div className="flex items-center gap-3">
                                <span className="font-semibold">
                                    {idNumberFormatter.format(item.value)} views
                                </span>
                                <a
                                    href={item.permalink}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="text-xs underline"
                                >
                                    Lihat Post
                                </a>
                            </div>
                        </li>
                    ))}
                </ol>
            )}
            {items.length > 0 && reason && (
                <p className="text-xs text-muted-foreground">{reason}</p>
            )}
        </div>
    );
}

export function ReportEvidenceView({
    evidence,
    periodLabel,
    comparisonLabel,
}: {
    evidence: ReportEvidence;
    periodLabel: string;
    comparisonLabel: string;
}) {
    const [comparePrevious, setComparePrevious] = useState(true);
    const platforms: ReportPlatform[] = ['facebook', 'instagram'];

    return (
        <div className="grid gap-6">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-semibold">Bukti & Metrik</h2>
                <Button
                    type="button"
                    variant={comparePrevious ? 'default' : 'outline'}
                    size="sm"
                    onClick={() => setComparePrevious((prev) => !prev)}
                >
                    Compare Previous Period
                </Button>
            </div>

            {platforms.map((platform) => {
                const metrics = evidence.metrics?.[platform] ?? [];
                const organic = evidence.ranking?.organic?.[platform] ?? [];
                const ads = evidence.ranking?.ads?.[platform] ?? [];
                const title =
                    platform === 'facebook' ? 'Facebook' : 'Instagram';

                return (
                    <Card key={platform}>
                        <CardHeader>
                            <CardTitle className="text-base">{title}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-6">
                            {metrics.length > 0 && (
                                <div className="overflow-x-auto">
                                    <Table>
                                        <TableHeader>
                                            <tr>
                                                <TableHead>Metrik</TableHead>
                                                {comparePrevious && (
                                                    <TableHead>
                                                        {comparisonLabel}
                                                    </TableHead>
                                                )}
                                                <TableHead>
                                                    {periodLabel}
                                                </TableHead>
                                                <TableHead>Perubahan</TableHead>
                                                <TableHead>Cakupan</TableHead>
                                            </tr>
                                        </TableHeader>
                                        <TableBody>
                                            {metrics.map((metric) => (
                                                <tr key={metric.id}>
                                                    <TableRowHeader>
                                                        {metric.label}
                                                    </TableRowHeader>
                                                    {comparePrevious && (
                                                        <TableCell>
                                                            {formatMetricValue(
                                                                metric.previous_value,
                                                                metric.unit,
                                                            )}
                                                        </TableCell>
                                                    )}
                                                    <TableCell className="font-medium">
                                                        {formatMetricValue(
                                                            metric.value,
                                                            metric.unit,
                                                        )}
                                                    </TableCell>
                                                    <TableCell>
                                                        {formatChange(metric)}
                                                    </TableCell>
                                                    <TableCell>
                                                        <Badge variant="outline">
                                                            {metric.scope}
                                                        </Badge>
                                                    </TableCell>
                                                </tr>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </div>
                            )}

                            <RankingList
                                title={`Top 3 Organik (${title})`}
                                items={organic}
                                reason={
                                    evidence.ranking?.reasons?.[
                                        `${platform}_organic`
                                    ]
                                }
                            />

                            <RankingList
                                title={`Top 3 Ads (${title})`}
                                items={ads}
                                reason={
                                    evidence.ranking?.reasons?.[
                                        `${platform}_ads`
                                    ]
                                }
                            />
                        </CardContent>
                    </Card>
                );
            })}
        </div>
    );
}
