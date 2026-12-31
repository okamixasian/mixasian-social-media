import { Head, Link, usePoll } from '@inertiajs/react';
import { ArrowLeft, Loader2 } from 'lucide-react';
import { useEffect } from 'react';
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

export default function ReportRunShow({
    client,
    report,
    run,
    versions,
}: Props) {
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

    return (
        <WorkspacePage title={`Report · ${client.name}`}>
            <Head title={`Report · ${client.name}`} />
            <div className="grid gap-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Button variant="outline" size="sm" asChild>
                        <Link href={clientReportsIndex(client.id)}>
                            <ArrowLeft />
                            Back to Reports
                        </Link>
                    </Button>
                    <div className="flex items-center gap-2">
                        {run.is_provisional && (
                            <Badge variant="outline">Sementara</Badge>
                        )}
                        <Badge
                            variant={
                                run.state === 'failed'
                                    ? 'destructive'
                                    : run.state === 'completed'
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

                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">
                            Ringkasan Proses & Periode
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <p className="text-muted-foreground">Periode</p>
                            <p className="font-medium">
                                {report.start_date} – {report.end_date}
                            </p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">Pembanding</p>
                            <p className="font-medium">
                                {run.comparison_start} – {run.comparison_end}
                            </p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">Zona Waktu</p>
                            <p className="font-medium">{run.timezone}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">Waktu Ukur</p>
                            <p className="font-medium">{run.cutoff_at}</p>
                        </div>
                    </CardContent>
                </Card>

                {run.error_code && (
                    <Card className="border-destructive/50">
                        <CardHeader>
                            <CardTitle className="text-base text-destructive">
                                Proses Terhenti
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-sm text-muted-foreground">
                            Kode kendala: <code>{run.error_code}</code>. Periksa
                            koneksi Meta atau izin akun klien sebelum mencoba
                            Generate ulang.
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">Riwayat Versi</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {versions.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No PDF Generated — belum ada versi tersimpan
                                untuk periode ini.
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
                                                v{version.version_no}
                                            </span>{' '}
                                            <span className="text-muted-foreground">
                                                ({version.origin})
                                            </span>
                                        </div>
                                        <Badge variant="outline">
                                            PDF: {version.pdf_state}
                                        </Badge>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            </div>
        </WorkspacePage>
    );
}
