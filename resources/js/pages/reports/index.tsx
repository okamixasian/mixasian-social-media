import { Head, router } from '@inertiajs/react';
import { FileBarChart2, Search } from 'lucide-react';
import { useState } from 'react';
import { ReportPeriodPicker } from '@/components/report-period-picker';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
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
import { WorkspacePage } from '@/components/workspace-page';
import { index as reportsIndex } from '@/routes/reports';

type ReportClientOption = {
    id: number;
    name: string;
    is_active: boolean;
    report_timezone: string | null;
    meta_connected: boolean;
    facebook_page_name: string | null;
    instagram_username: string | null;
};

type ReportVersionSummary = {
    id: number;
    version_no: number;
    origin: string;
    pdf_state: string;
    created_at: string | null;
    expires_at: string;
};

type ReportGroup = {
    report_id: number;
    client_id: number;
    client_name: string;
    start_date: string;
    end_date: string;
    status:
        | 'processing'
        | 'needs_review'
        | 'ready_to_download'
        | 'no_report_yet';
    latest_run: {
        id: number;
        state: string;
        stage: string;
        error_code: string | null;
        is_provisional: boolean;
        updated_at: string | null;
    } | null;
    versions: ReportVersionSummary[];
};

type Props = {
    clients: ReportClientOption[];
    filters: {
        client: number | null;
        q: string;
        period: string;
        status: string;
    };
    periods: string[];
    groups: {
        data: ReportGroup[];
        current_page: number;
        last_page: number;
        total: number;
        per_page: number;
    };
};

const statusLabels: Record<ReportGroup['status'], string> = {
    processing: 'Processing',
    needs_review: 'Needs Review',
    ready_to_download: 'Ready to Download',
    no_report_yet: 'No Report Yet',
};

const statusVariants: Record<
    ReportGroup['status'],
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    processing: 'secondary',
    needs_review: 'destructive',
    ready_to_download: 'default',
    no_report_yet: 'outline',
};

function formatPeriodLabel(period: string): string {
    const [start, end] = period.split('..');
    return end ? `${start} – ${end}` : period;
}

export default function ReportsIndex({
    clients,
    filters,
    periods,
    groups,
}: Props) {
    const [search, setSearch] = useState(filters.q);

    function applyFilter(patch: Partial<Props['filters']>) {
        const next = {
            client: filters.client,
            q: search,
            period: filters.period,
            status: filters.status,
            ...patch,
        };

        const query: Record<string, string | number> = {};
        if (next.client !== null) query.client = next.client;
        if (next.q.trim() !== '') query.q = next.q.trim();
        if (next.period !== '') query.period = next.period;
        if (next.status !== '') query.status = next.status;

        router.get(reportsIndex.url({ query }), {}, { preserveState: true });
    }

    if (clients.length === 0) {
        return (
            <WorkspacePage title="Reports">
                <Head title="Reports" />
                <Card>
                    <CardContent className="flex flex-col items-center gap-3 py-12 text-center">
                        <FileBarChart2
                            aria-hidden="true"
                            className="size-10 text-muted-foreground"
                        />
                        <p className="text-base font-medium">
                            Belum ada klien yang ditugaskan. Hubungi Superadmin.
                        </p>
                    </CardContent>
                </Card>
            </WorkspacePage>
        );
    }

    return (
        <WorkspacePage title="Reports">
            <Head title="Reports" />
            <div className="grid gap-6">
                <Card>
                    <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3 pb-4">
                        <CardTitle className="text-lg">
                            Daftar Laporan
                        </CardTitle>
                        <ReportPeriodPicker
                            clients={clients}
                            defaultClientId={filters.client}
                        />
                    </CardHeader>
                    <CardContent className="grid gap-4">
                        <div className="flex flex-wrap items-center gap-3">
                            <form
                                className="relative min-w-52 flex-1"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    applyFilter({ q: search });
                                }}
                            >
                                <Search
                                    aria-hidden="true"
                                    className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.currentTarget.value)
                                    }
                                    placeholder="Cari klien, tanggal, atau versi (v1)..."
                                    aria-label="Cari laporan"
                                    className="pl-9"
                                />
                            </form>

                            <Select
                                value={
                                    filters.client !== null
                                        ? String(filters.client)
                                        : 'all'
                                }
                                onValueChange={(value) =>
                                    applyFilter({
                                        client:
                                            value === 'all'
                                                ? null
                                                : Number(value),
                                        period: '',
                                    })
                                }
                            >
                                <SelectTrigger
                                    className="w-48"
                                    aria-label="Filter klien"
                                >
                                    <SelectValue placeholder="Semua Klien" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Semua Klien
                                    </SelectItem>
                                    {clients.map((client) => (
                                        <SelectItem
                                            key={client.id}
                                            value={String(client.id)}
                                        >
                                            {client.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select
                                value={filters.period || 'all'}
                                onValueChange={(value) =>
                                    applyFilter({
                                        period: value === 'all' ? '' : value,
                                    })
                                }
                            >
                                <SelectTrigger
                                    className="w-52"
                                    aria-label="Filter periode"
                                >
                                    <SelectValue placeholder="All Periods" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All Periods
                                    </SelectItem>
                                    {periods.map((period) => (
                                        <SelectItem key={period} value={period}>
                                            {formatPeriodLabel(period)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select
                                value={filters.status || 'all'}
                                onValueChange={(value) =>
                                    applyFilter({
                                        status: value === 'all' ? '' : value,
                                    })
                                }
                            >
                                <SelectTrigger
                                    className="w-48"
                                    aria-label="Filter status"
                                >
                                    <SelectValue placeholder="All Statuses" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All Statuses
                                    </SelectItem>
                                    <SelectItem value="processing">
                                        Processing
                                    </SelectItem>
                                    <SelectItem value="needs_review">
                                        Needs Review
                                    </SelectItem>
                                    <SelectItem value="ready_to_download">
                                        Ready to Download
                                    </SelectItem>
                                    <SelectItem value="no_report_yet">
                                        No Report Yet
                                    </SelectItem>
                                </SelectContent>
                            </Select>

                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => applyFilter({ q: search })}
                            >
                                Terapkan
                            </Button>
                        </div>

                        {groups.data.length === 0 ? (
                            <div className="rounded-lg border border-dashed py-10 text-center text-sm text-muted-foreground">
                                Belum ada laporan yang sesuai dengan filter.
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <tr>
                                            <TableHead>Klien</TableHead>
                                            <TableHead>Periode</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead>Versi</TableHead>
                                            <TableHead className="text-right">
                                                Aksi
                                            </TableHead>
                                        </tr>
                                    </TableHeader>
                                    <TableBody>
                                        {groups.data.map((group) => (
                                            <tr key={group.report_id}>
                                                <TableRowHeader>
                                                    {group.client_name}
                                                </TableRowHeader>
                                                <TableCell>
                                                    {group.start_date} –{' '}
                                                    {group.end_date}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge
                                                        variant={
                                                            statusVariants[
                                                                group.status
                                                            ]
                                                        }
                                                    >
                                                        {
                                                            statusLabels[
                                                                group.status
                                                            ]
                                                        }
                                                    </Badge>
                                                </TableCell>
                                                <TableCell>
                                                    {group.versions.length > 0
                                                        ? group.versions
                                                              .map(
                                                                  (v) =>
                                                                      `v${v.version_no}`,
                                                              )
                                                              .join(', ')
                                                        : 'No PDF Generated'}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {group.latest_run ? (
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                router.visit(
                                                                    `/clients/${group.client_id}/reports/runs/${group.latest_run?.id}`,
                                                                )
                                                            }
                                                        >
                                                            View Report
                                                        </Button>
                                                    ) : (
                                                        <span className="text-xs text-muted-foreground">
                                                            -
                                                        </span>
                                                    )}
                                                </TableCell>
                                            </tr>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </WorkspacePage>
    );
}
