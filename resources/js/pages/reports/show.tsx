import { Head, Link, usePoll } from '@inertiajs/react';
import { ArrowLeft, CalendarDays, History, Loader2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    AccountPerformanceTab,
    ContentPerformanceTab,
    RecommendationsTab,
} from '@/components/report-performance-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { WorkspacePage } from '@/components/workspace-page';
import { index as clientReportsIndex } from '@/routes/clients/reports';
import type { ReportEvidence, ReportVersionSummary } from '@/types/report';

type Props = {
    client: {
        id: number;
        name: string;
        is_active: boolean;
        report_timezone: string | null;
    };
    report: {
        id: number;
        start_date: string;
        end_date: string;
        last_version_no: number;
        latest_version_no: number | null;
    };
    run: {
        id: number;
        state: string;
        stage: string;
        timezone: string;
        comparison_start: string;
        comparison_end: string;
        cutoff_at: string;
        is_provisional: boolean;
        error_code: string | null;
        evidence: ReportEvidence | null;
        draft: Record<string, unknown> | null;
        started_at: string | null;
        finished_at: string | null;
        updated_at: string | null;
        is_polling: boolean;
    };
    versions: ReportVersionSummary[];
};

type ReportViewTab =
    | 'overview'
    | 'account'
    | 'content'
    | 'recommendations'
    | 'preview';

const viewTabs: Array<{ key: ReportViewTab; label: string; subtitle: string }> =
    [
        {
            key: 'overview',
            label: 'Overview',
            subtitle: 'Ringkasan periode laporan dan kondisi data.',
        },
        {
            key: 'account',
            label: 'Account Performance',
            subtitle: 'Performa akun Facebook & Instagram.',
        },
        {
            key: 'content',
            label: 'Content Performance',
            subtitle: 'Peringkat Top 3 Organic dan Top 3 Ads.',
        },
        {
            key: 'recommendations',
            label: 'Recommendations',
            subtitle: 'Ringkasan dan rekomendasi kampanye berikutnya.',
        },
        {
            key: 'preview',
            label: 'Report Preview',
            subtitle: 'Riwayat versi dan status dokumen laporan.',
        },
    ];

const stateLabels: Record<string, string> = {
    queued: 'Dalam Antrean',
    verifying: 'Memeriksa Akses',
    collecting: 'Mengambil Data Meta',
    calculating: 'Menghitung Metrik',
    narrating: 'Menyusun Draf',
    awaiting_text: 'Menunggu Narasi Manual',
    draft_ready: 'Draf Siap',
    completed: 'Selesai',
    failed: 'Gagal',
    cancelled: 'Dibatalkan',
};

const activeStages = [
    { key: 'queued', label: 'Antrean' },
    { key: 'verifying', label: 'Akses' },
    { key: 'collecting', label: 'Data Meta' },
    { key: 'calculating', label: 'Metrik' },
    { key: 'narrating', label: 'Draf' },
] as const;

const stageDescriptions: Record<string, string> = {
    queued: 'Menunggu giliran pemrosesan laporan di server.',
    verifying: 'Memeriksa izin akses dan koneksi akun Meta klien.',
    collecting: 'Mengambil data postingan dan insight dari Meta Graph API.',
    calculating: 'Menghitung metrik performa dan perbandingan periode.',
    narrating: 'Menyusun ringkasan dan draf laporan.',
};

export default function ReportRunShow({
    client,
    report,
    run,
    versions,
}: Props) {
    const [activeTab, setActiveTab] = useState<ReportViewTab>('overview');
    const { start, stop } = usePoll(
        3000,
        { only: ['run', 'versions', 'report'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (run.is_polling) {
            start();
        } else {
            stop();
        }
        return () => stop();
    }, [run.is_polling, start, stop]);

    const activeStageIndex = activeStages.findIndex(
        (step) => step.key === run.state || step.key === run.stage,
    );
    const currentTabMeta =
        viewTabs.find((tab) => tab.key === activeTab) ?? viewTabs[0];

    const fbPostsMetric = run.evidence?.metrics?.facebook?.[0];
    const fbViewsMetric = run.evidence?.metrics?.facebook?.[1];
    const igPostsMetric = run.evidence?.metrics?.instagram?.[0];
    const igViewsMetric = run.evidence?.metrics?.instagram?.[1];

    return (
        <WorkspacePage title={`Report · ${client.name}`}>
            <Head title={`Report · ${client.name}`} />
            <div className="grid gap-5">
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card px-4 py-3">
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <Link
                            href={clientReportsIndex(client.id)}
                            className="inline-flex items-center gap-1.5 font-medium text-primary hover:underline"
                        >
                            <ArrowLeft className="size-4" />
                            Client Reports
                        </Link>
                        <span className="text-muted-foreground">/</span>
                        <span className="font-semibold">{client.name}</span>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {run.is_provisional && (
                            <Badge variant="outline" className="rounded-full">
                                Sementara
                            </Badge>
                        )}
                        <span className="inline-flex items-center gap-1.5 rounded-full border border-primary/30 bg-background/50 px-3 py-1 text-xs font-medium">
                            <History className="size-3.5 text-primary" />
                            {report.start_date} – {report.end_date}
                        </span>
                        <Badge
                            className="rounded-full"
                            variant={
                                run.state === 'failed'
                                    ? 'destructive'
                                    : run.state === 'completed' ||
                                        run.state === 'draft_ready'
                                      ? 'default'
                                      : 'secondary'
                            }
                        >
                            {run.is_polling && (
                                <Loader2 className="mr-1 size-3 animate-spin" />
                            )}
                            {stateLabels[run.state] ?? run.state}
                        </Badge>
                    </div>
                </div>

                <div>
                    <h1 className="text-2xl font-extrabold tracking-tight sm:text-3xl">
                        {currentTabMeta.label}
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {currentTabMeta.subtitle} Periode {report.start_date} –{' '}
                        {report.end_date}.
                    </p>
                </div>

                {run.is_polling ? (
                    <Card
                        role="status"
                        aria-live="polite"
                        className="rounded-xl border-primary/25 bg-card"
                    >
                        <CardContent className="flex flex-col items-center justify-center px-6 py-14 text-center">
                            <div className="mb-4 flex size-16 items-center justify-center rounded-full bg-primary/10">
                                <Loader2 className="size-8 animate-spin text-primary" />
                            </div>
                            <h2 className="text-lg font-semibold">
                                {stateLabels[run.state] ?? 'Memproses Laporan'}
                            </h2>
                            <p className="mt-1 max-w-md text-sm text-muted-foreground">
                                {stageDescriptions[run.state] ??
                                    stageDescriptions[run.stage] ??
                                    `Sedang menyiapkan laporan untuk ${client.name}.`}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Halaman ini diperbarui otomatis setiap 3 detik.
                            </p>
                            <div className="mt-6 flex flex-wrap items-center justify-center gap-2">
                                {activeStages.map((step, index) => {
                                    const isCurrent =
                                        index === activeStageIndex;
                                    const isDone = activeStageIndex > index;
                                    return (
                                        <span
                                            key={step.key}
                                            className={`rounded-full px-3 py-1 text-xs font-medium transition-colors ${
                                                isCurrent
                                                    ? 'bg-primary text-primary-foreground'
                                                    : isDone
                                                      ? 'bg-primary/15 text-primary'
                                                      : 'bg-muted text-muted-foreground'
                                            }`}
                                        >
                                            {step.label}
                                        </span>
                                    );
                                })}
                            </div>
                        </CardContent>
                    </Card>
                ) : (
                    <>
                        <div className="flex flex-wrap items-center gap-2">
                            {viewTabs.map((tab) => {
                                const isActive = tab.key === activeTab;
                                return (
                                    <Button
                                        key={tab.key}
                                        type="button"
                                        size="sm"
                                        variant={
                                            isActive ? 'default' : 'outline'
                                        }
                                        className="rounded-full px-4"
                                        onClick={() => setActiveTab(tab.key)}
                                    >
                                        {tab.label}
                                    </Button>
                                );
                            })}
                        </div>

                        {run.error_code && (
                            <Card className="rounded-xl border-destructive/50">
                                <CardHeader>
                                    <CardTitle className="text-base text-destructive">
                                        Proses Terhenti
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="text-sm text-muted-foreground">
                                    Kode kendala:{' '}
                                    <code>{run.error_code}</code>. Periksa
                                    koneksi Meta atau izin akun klien sebelum
                                    mencoba Generate ulang.
                                </CardContent>
                            </Card>
                        )}

                        {activeTab === 'overview' && (
                            <div className="grid gap-5">
                                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                    <Card className="rounded-xl">
                                        <CardContent className="p-4">
                                            <p className="text-xs text-muted-foreground">
                                                Instagram Views
                                            </p>
                                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                                {igViewsMetric?.value ?? 'N/A'}
                                            </p>
                                            <p className="mt-0.5 text-xs text-muted-foreground">
                                                {igPostsMetric?.value ?? 0}{' '}
                                                konten
                                            </p>
                                        </CardContent>
                                    </Card>
                                    <Card className="rounded-xl">
                                        <CardContent className="p-4">
                                            <p className="text-xs text-muted-foreground">
                                                Facebook Views
                                            </p>
                                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                                {fbViewsMetric?.value ?? 'N/A'}
                                            </p>
                                            <p className="mt-0.5 text-xs text-muted-foreground">
                                                {fbPostsMetric?.value ?? 0}{' '}
                                                konten
                                            </p>
                                        </CardContent>
                                    </Card>
                                    <Card className="rounded-xl">
                                        <CardContent className="p-4">
                                            <p className="text-xs text-muted-foreground">
                                                Periode Pembanding
                                            </p>
                                            <p className="mt-1 inline-flex items-center gap-1.5 text-sm font-semibold">
                                                <CalendarDays className="size-4 text-primary" />
                                                {run.comparison_start} –{' '}
                                                {run.comparison_end}
                                            </p>
                                        </CardContent>
                                    </Card>
                                    <Card className="rounded-xl">
                                        <CardContent className="p-4">
                                            <p className="text-xs text-muted-foreground">
                                                Zona Waktu & Cutoff
                                            </p>
                                            <p className="mt-1 text-sm font-semibold">
                                                {run.timezone}
                                            </p>
                                            <p className="mt-0.5 truncate text-xs text-muted-foreground">
                                                {run.cutoff_at}
                                            </p>
                                        </CardContent>
                                    </Card>
                                </div>

                                {run.evidence?.sources &&
                                    run.evidence.sources.length > 0 && (
                                        <Card className="rounded-xl">
                                            <CardHeader className="pb-3">
                                                <CardTitle className="text-base">
                                                    Kondisi Data Sumber
                                                </CardTitle>
                                            </CardHeader>
                                            <CardContent className="grid gap-3 sm:grid-cols-2">
                                                {run.evidence.sources.map(
                                                    (source) => (
                                                        <div
                                                            key={
                                                                source.platform
                                                            }
                                                            className="flex flex-col gap-1 rounded-lg border bg-background/40 p-3 text-sm"
                                                        >
                                                            <div className="flex items-center justify-between gap-2">
                                                                <span className="font-semibold capitalize">
                                                                    {
                                                                        source.platform
                                                                    }
                                                                </span>
                                                                <Badge
                                                                    variant="outline"
                                                                    className="rounded-full capitalize"
                                                                >
                                                                    {
                                                                        source.status
                                                                    }
                                                                </Badge>
                                                            </div>
                                                            {source.reason && (
                                                                <p className="text-xs text-muted-foreground">
                                                                    {
                                                                        source.reason
                                                                    }
                                                                </p>
                                                            )}
                                                        </div>
                                                    ),
                                                )}
                                            </CardContent>
                                        </Card>
                                    )}
                            </div>
                        )}

                        {activeTab === 'account' &&
                            (run.evidence ? (
                                <AccountPerformanceTab
                                    evidence={run.evidence}
                                />
                            ) : (
                                <Card className="rounded-xl">
                                    <CardContent className="py-10 text-center text-sm text-muted-foreground">
                                        Data metrik belum tersedia untuk laporan
                                        ini.
                                    </CardContent>
                                </Card>
                            ))}

                        {activeTab === 'content' &&
                            (run.evidence ? (
                                <ContentPerformanceTab
                                    evidence={run.evidence}
                                />
                            ) : (
                                <Card className="rounded-xl">
                                    <CardContent className="py-10 text-center text-sm text-muted-foreground">
                                        Data peringkat konten belum tersedia
                                        untuk laporan ini.
                                    </CardContent>
                                </Card>
                            ))}

                        {activeTab === 'recommendations' && (
                            <RecommendationsTab
                                draft={run.draft}
                                clientName={client.name}
                            />
                        )}

                        {activeTab === 'preview' && (
                            <Card className="rounded-xl">
                                <CardHeader>
                                    <CardTitle className="text-lg">
                                        Riwayat Versi
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    {versions.length === 0 ? (
                                        <p className="text-sm text-muted-foreground">
                                            No PDF Generated — belum ada versi
                                            tersimpan untuk periode ini.
                                        </p>
                                    ) : (
                                        <ul className="divide-y">
                                            {versions.map((version) => (
                                                <li
                                                    key={version.id}
                                                    className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm"
                                                >
                                                    <div>
                                                        <span className="font-semibold">
                                                            v
                                                            {version.version_no}
                                                        </span>{' '}
                                                        <span className="text-muted-foreground">
                                                            ({version.origin})
                                                        </span>
                                                    </div>
                                                    <Badge
                                                        variant="outline"
                                                        className="rounded-full"
                                                    >
                                                        PDF: {version.pdf_state}
                                                    </Badge>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </CardContent>
                            </Card>
                        )}
                    </>
                )}
            </div>
        </WorkspacePage>
    );
}
