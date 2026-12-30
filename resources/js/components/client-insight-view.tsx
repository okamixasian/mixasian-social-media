import { Link, router } from '@inertiajs/react';
import { ArrowLeft, ExternalLink, Image } from 'lucide-react';
import { contentLabel } from '@/lib/content-label';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRowHeader,
} from '@/components/ui/table';
import { show } from '@/routes/clients';
import type {
    ClientInsights,
    InsightPost,
    InsightStatus,
} from '@/types/client-content';

const platformLabels = { instagram: 'Instagram', facebook: 'Facebook' };
const formatLabels = { feed: 'Feed', reels: 'Reels', story: 'Story' };
const statuses: Record<InsightStatus, string> = {
    ready: '',
    pending: 'Insight menunggu sinkronisasi.',
    unavailable: 'Meta belum menyediakan metrik untuk postingan ini.',
    reconnect: 'Hubungkan ulang akun Meta dengan izin baca Insight.',
    error: 'Pengambilan Insight gagal. Mixasian akan mencoba lagi.',
    missing_id: 'ID postingan Meta belum tersedia di catatan publikasi.',
};
const labels = {
    reach: 'Jangkauan',
    views: 'Tayangan',
    interactions: 'Interaksi',
};
const metrics = ['reach', 'views', 'interactions'] as const;
const number = new Intl.NumberFormat('id-ID');
const dates = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Asia/Makassar',
});

const formatMetric = (value: number | null) =>
    value === null ? '—' : number.format(value);
const formatDate = (date: string) => dates.format(new Date(date)) + ' WITA';

export function ClientInsightView({
    clientId,
    insights,
}: {
    clientId: number;
    insights: ClientInsights;
}) {
    const { detail, period, platform, summaries } = insights;
    const query = {
        tab: 'insight',
        insight_days: period,
        insight_platform: platform,
    };

    function apply(nextPeriod: string, nextPlatform: string) {
        router.get(
            show.url(clientId),
            {
                ...query,
                insight_days: nextPeriod,
                insight_platform: nextPlatform,
                insight_post: detail?.id,
            },
            {
                only: ['insights'],
                preserveScroll: true,
                preserveState: true,
            },
        );
    }

    return (
        <section aria-label="Insight" className="grid gap-5">
            {detail && (
                <section
                    aria-labelledby="insight-post-title"
                    className="grid gap-4 rounded-lg border bg-card p-4 sm:p-5"
                >
                    <div className="flex flex-wrap items-start justify-between gap-2">
                        <div className="min-w-0">
                            <h2
                                id="insight-post-title"
                                className="text-xl font-semibold wrap-anywhere"
                            >
                                {contentLabel(detail)}
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {formatLabels[detail.format]} · Insight
                                postingan
                            </p>
                        </div>
                        <Button asChild variant="outline" size="sm">
                            <Link href={show(clientId, { query })}>
                                <ArrowLeft /> Kembali ke ringkasan
                            </Link>
                        </Button>
                    </div>
                    <div className="grid gap-3 md:grid-cols-2">
                        {detail.publications.map((post) => (
                            <PublicationDetail
                                key={post.platform}
                                post={post}
                            />
                        ))}
                    </div>
                </section>
            )}

            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 className="text-lg font-semibold">
                        Ringkasan performa
                    </h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Periode mengikuti tanggal tayang. Metrik dihitung sejak
                        tiap postingan tayang.
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Select
                        value={period}
                        onValueChange={(value) => apply(value, platform)}
                    >
                        <SelectTrigger aria-label="Periode Insight">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="7">7 hari terakhir</SelectItem>
                            <SelectItem value="30">30 hari terakhir</SelectItem>
                            <SelectItem value="90">90 hari terakhir</SelectItem>
                            <SelectItem value="all">Semua periode</SelectItem>
                        </SelectContent>
                    </Select>
                    <Select
                        value={platform}
                        onValueChange={(value) => apply(period, value)}
                    >
                        <SelectTrigger aria-label="Platform Insight">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Semua</SelectItem>
                            <SelectItem value="instagram">Instagram</SelectItem>
                            <SelectItem value="facebook">Facebook</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
            </div>

            {summaries.map((summary) => (
                <section
                    key={summary.platform}
                    aria-label={platformLabels[summary.platform]}
                    className="overflow-hidden rounded-lg border bg-card"
                >
                    <div className="grid gap-4 p-4 sm:p-5">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h3 className="text-base font-semibold">
                                {platformLabels[summary.platform]}
                            </h3>
                            <Badge variant="outline">Sejak tayang</Badge>
                        </div>
                        <dl className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            <Metric
                                label="Konten tayang"
                                value={summary.published}
                            />
                            {metrics.map((key) => (
                                <Metric
                                    key={key}
                                    label={
                                        key === 'interactions' &&
                                        summary.platform === 'facebook'
                                            ? 'Interaksi (reaksi)'
                                            : labels[key]
                                    }
                                    value={summary.metrics[key].value}
                                    coverage={
                                        summary.metrics[key].available !==
                                            summary.published &&
                                        summary.metrics[key].available > 0
                                            ? number.format(
                                                  summary.metrics[key]
                                                      .available,
                                              ) +
                                              ' dari ' +
                                              number.format(summary.published) +
                                              ' postingan'
                                            : undefined
                                    }
                                />
                            ))}
                        </dl>
                        {summary.updatedAt && (
                            <p className="text-xs text-muted-foreground">
                                Data terbaru diperbarui{' '}
                                {formatDate(summary.updatedAt)}. Jangkauan
                                dijumlahkan per postingan.
                            </p>
                        )}
                        {Object.entries(summary.statuses).some(
                            ([status, count]) =>
                                status !== 'ready' && count > 0,
                        ) && (
                            <ul className="grid gap-1 text-sm text-muted-foreground">
                                {Object.entries(summary.statuses).map(
                                    ([status, count]) =>
                                        status !== 'ready' &&
                                        count > 0 && (
                                            <li key={status}>
                                                {number.format(count)} postingan
                                                ·{' '}
                                                {
                                                    statuses[
                                                        status as InsightStatus
                                                    ]
                                                }
                                            </li>
                                        ),
                                )}
                            </ul>
                        )}
                    </div>

                    <div className="border-t px-4 py-3 sm:px-5">
                        <h4 className="text-sm font-semibold">
                            Konten teratas
                        </h4>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Diurutkan berdasarkan{' '}
                            {summary.platform === 'facebook'
                                ? 'jumlah reaksi'
                                : 'total interaksi'}{' '}
                            tertinggi. Postingan tanpa data tampil di bawah.
                        </p>
                    </div>
                    <Table>
                        <TableHeader>
                            <tr>
                                <TableHead>Postingan</TableHead>
                                <TableHead className="w-24 text-right sm:w-36">
                                    Interaksi
                                </TableHead>
                            </tr>
                        </TableHeader>
                        <TableBody>
                            {summary.top.map((post) => (
                                <tr key={post.id}>
                                    <TableRowHeader>
                                        <div className="flex items-center gap-3">
                                            <PostThumbnail post={post} />
                                            <div className="min-w-0 wrap-anywhere">
                                                <Link
                                                    href={show(clientId, {
                                                        query: {
                                                            ...query,
                                                            insight_post:
                                                                post.id,
                                                        },
                                                    })}
                                                    className="rounded-sm font-medium underline-offset-4 hover:text-primary hover:underline focus-visible:ring-2 focus-visible:outline-none"
                                                >
                                                    {contentLabel(post)}
                                                </Link>
                                                <p className="mt-0.5 text-xs font-normal text-muted-foreground">
                                                    {formatLabels[post.format]}
                                                    {post.publishedAt
                                                        ? ' · ' +
                                                          formatDate(
                                                              post.publishedAt,
                                                          )
                                                        : ''}
                                                </p>
                                            </div>
                                        </div>
                                    </TableRowHeader>
                                    <TableCell className="text-right tabular-nums">
                                        {formatMetric(
                                            post.metrics.interactions,
                                        )}
                                    </TableCell>
                                </tr>
                            ))}
                            {summary.top.length === 0 && (
                                <tr>
                                    <TableCell
                                        colSpan={2}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        Belum ada konten tayang pada periode
                                        ini.
                                    </TableCell>
                                </tr>
                            )}
                        </TableBody>
                    </Table>
                </section>
            ))}
        </section>
    );
}

function Metric({
    label,
    value,
    coverage,
}: {
    label: string;
    value: number | null;
    coverage?: string;
}) {
    return (
        <div className="grid content-start gap-1 rounded-md border bg-background p-3">
            <dt className="text-xs font-medium text-muted-foreground">
                {label}
            </dt>
            <dd className="text-lg font-semibold tabular-nums sm:text-xl">
                {value === null ? (
                    <span aria-label="Data belum tersedia">—</span>
                ) : (
                    formatMetric(value)
                )}
            </dd>
            {coverage && (
                <dd className="text-xs text-muted-foreground">{coverage}</dd>
            )}
        </div>
    );
}

function PostThumbnail({ post }: { post: InsightPost }) {
    return (
        <div
            aria-hidden="true"
            className="relative grid size-10 shrink-0 place-items-center overflow-hidden rounded-md bg-muted text-muted-foreground"
        >
            <Image className="size-4" />
            {post.thumbnail && (
                <img
                    key={post.thumbnail}
                    src={post.thumbnail}
                    alt=""
                    loading="lazy"
                    referrerPolicy="no-referrer"
                    className="absolute inset-0 size-full object-cover"
                    onError={(event) => {
                        event.currentTarget.style.display = 'none';
                    }}
                />
            )}
        </div>
    );
}

function PublicationDetail({ post }: { post: InsightPost }) {
    return (
        <article className="grid content-start gap-3 rounded-lg border bg-background p-3 sm:p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-2">
                    <PostThumbnail post={post} />
                    <h3 className="font-semibold">
                        {platformLabels[post.platform]}
                    </h3>
                </div>
                <Badge variant="outline">Sejak tayang</Badge>
            </div>
            {post.publishedAt && (
                <p className="text-sm text-muted-foreground">
                    Tayang {formatDate(post.publishedAt)}
                </p>
            )}
            <dl className="grid grid-cols-1 gap-2 min-[390px]:grid-cols-3">
                {metrics.map((key) => (
                    <Metric
                        key={key}
                        label={
                            key === 'interactions' &&
                            post.platform === 'facebook'
                                ? 'Interaksi (reaksi)'
                                : labels[key]
                        }
                        value={post.metrics[key]}
                    />
                ))}
            </dl>
            {post.platform === 'facebook' &&
                post.format === 'reels' &&
                post.metrics.views !== null && (
                    <p className="text-xs text-muted-foreground">
                        Tayangan Reels dihitung sebagai pemutaran.
                    </p>
                )}
            {post.updatedAt && (
                <p className="text-xs text-muted-foreground">
                    Diperbarui {formatDate(post.updatedAt)}
                </p>
            )}
            {post.status !== 'ready' && (
                <p className="text-sm text-muted-foreground">
                    {statuses[post.status]}
                </p>
            )}
            {post.permalink && (
                <Button
                    asChild
                    size="sm"
                    variant="outline"
                    className="justify-self-start"
                >
                    <a href={post.permalink} target="_blank" rel="noreferrer">
                        Buka postingan <ExternalLink />
                    </a>
                </Button>
            )}
        </article>
    );
}
