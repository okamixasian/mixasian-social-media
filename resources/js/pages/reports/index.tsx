import { Head, router } from '@inertiajs/react';
import { ArrowRight, CalendarDays, FileBarChart2, Search } from 'lucide-react';
import { useState } from 'react';
import { ReportPeriodPicker } from '@/components/report-period-picker';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { WorkspacePage } from '@/components/workspace-page';
import { index as clientReportsIndex } from '@/routes/clients/reports';
import type { ReportClientOption, ReportGroup } from '@/types/report';

type Props = {
    client: ReportClientOption | null;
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

const statusBadgeClasses: Record<ReportGroup['status'], string> = {
    processing: 'border-primary/40 bg-primary/10 text-primary',
    needs_review: 'border-amber-500/40 bg-amber-500/10 text-amber-400',
    ready_to_download:
        'border-emerald-500/40 bg-emerald-500/10 text-emerald-400',
    no_report_yet: 'border-border bg-muted text-muted-foreground',
};

function formatPeriodLabel(period: string): string {
    const [start, end] = period.split('..');
    return end ? `${start} – ${end}` : period;
}

function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

export default function ReportsIndex({
    client,
    clients,
    filters,
    periods,
    groups,
}: Props) {
    const [search, setSearch] = useState(filters.q);

    function applyFilter(patch: Partial<Props['filters']>) {
        if (!client) {
            return;
        }

        const next = {
            q: search,
            period: filters.period,
            status: filters.status,
            ...patch,
        };

        const query: Record<string, string> = {};
        if (next.q.trim() !== '') query.q = next.q.trim();
        if (next.period !== '') query.period = next.period;
        if (next.status !== '') query.status = next.status;

        router.get(
            clientReportsIndex.url(client.id, { query }),
            {},
            { preserveState: true },
        );
    }

    if (!client) {
        return (
            <WorkspacePage title="Reports">
                <Head title="Reports" />
                <Card className="rounded-xl">
                    <CardContent className="flex flex-col items-center gap-3 py-12 text-center">
                        <FileBarChart2
                            aria-hidden="true"
                            className="size-10 text-muted-foreground"
                        />
                        <p className="text-base font-medium">
                            No clients assigned yet. Contact an Admin.
                        </p>
                    </CardContent>
                </Card>
            </WorkspacePage>
        );
    }

    const pageTitle = `Reports · ${client.name}`;

    return (
        <WorkspacePage title={pageTitle}>
            <Head title={pageTitle} />
            <div className="grid gap-5">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-extrabold tracking-tight sm:text-3xl">
                            Reports
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            View all generated report versions for {client.name}
                            .
                        </p>
                    </div>
                    <ReportPeriodPicker
                        clients={clients}
                        defaultClientId={client.id}
                    />
                </div>

                <Card className="rounded-xl">
                    <CardContent className="grid gap-4 p-4 sm:grid-cols-[minmax(0,1fr)_13rem_12rem] sm:p-5">
                        <form
                            className="grid gap-1.5"
                            onSubmit={(event) => {
                                event.preventDefault();
                                applyFilter({ q: search });
                            }}
                        >
                            <Label
                                htmlFor="report-search"
                                className="text-xs text-muted-foreground"
                            >
                                Search Period or Version
                            </Label>
                            <div className="relative">
                                <Search
                                    aria-hidden="true"
                                    className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    id="report-search"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.currentTarget.value)
                                    }
                                    placeholder="Search date or version (v1)..."
                                    className="pl-9"
                                />
                            </div>
                        </form>

                        <div className="grid gap-1.5">
                            <Label className="text-xs text-muted-foreground">
                                Report Period
                            </Label>
                            <Select
                                value={filters.period || 'all'}
                                onValueChange={(value) =>
                                    applyFilter({
                                        period: value === 'all' ? '' : value,
                                    })
                                }
                            >
                                <SelectTrigger
                                    className="w-full"
                                    aria-label="Filter period"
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
                        </div>

                        <div className="grid gap-1.5">
                            <Label className="text-xs text-muted-foreground">
                                Report Status
                            </Label>
                            <Select
                                value={filters.status || 'all'}
                                onValueChange={(value) =>
                                    applyFilter({
                                        status: value === 'all' ? '' : value,
                                    })
                                }
                            >
                                <SelectTrigger
                                    className="w-full"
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
                        </div>
                    </CardContent>
                </Card>

                <Card className="overflow-hidden rounded-xl">
                    <div className="flex items-center gap-3 border-b bg-background/30 px-5 py-4">
                        <div className="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/15 text-sm font-bold text-primary">
                            {initials(client.name) || 'CL'}
                        </div>
                        <div className="min-w-0">
                            <p className="truncate font-semibold">
                                {client.name}
                            </p>
                            <p className="truncate text-xs text-muted-foreground">
                                FB:{' '}
                                {client.facebook_page_name || 'Not connected'} |
                                IG:{' '}
                                {client.instagram_username
                                    ? `@${client.instagram_username}`
                                    : 'Not connected'}
                            </p>
                        </div>
                    </div>

                    <CardContent className="divide-y p-0">
                        {groups.data.length === 0 ? (
                            <div className="px-5 py-12 text-center text-sm text-muted-foreground">
                                No reports yet for {client.name}. Click{' '}
                                <strong>Generate Report</strong> to start.
                            </div>
                        ) : (
                            groups.data.map((group) => (
                                <div
                                    key={group.report_id}
                                    className="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div className="grid gap-1.5">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-semibold">
                                                {client.name}
                                            </span>
                                            <span className="text-muted-foreground">
                                                —
                                            </span>
                                            <span className="inline-flex items-center gap-1.5 text-sm text-muted-foreground">
                                                <CalendarDays className="size-3.5" />
                                                {group.start_date} –{' '}
                                                {group.end_date}
                                            </span>
                                            <Badge
                                                variant="outline"
                                                className={`rounded-full border px-2.5 py-0.5 text-xs font-medium ${statusBadgeClasses[group.status]}`}
                                            >
                                                {statusLabels[group.status]}
                                            </Badge>
                                        </div>

                                        <div className="flex flex-wrap items-center gap-2">
                                            {group.versions.length > 0 ? (
                                                group.versions.map((v) => (
                                                    <span
                                                        key={v.id}
                                                        className="inline-flex items-center gap-1.5 text-xs text-muted-foreground"
                                                    >
                                                        <span className="rounded-full border border-primary/30 bg-primary/10 px-2 py-0.5 font-medium text-primary">
                                                            v{v.version_no}
                                                        </span>
                                                        <span>
                                                            PDF: {v.pdf_state}
                                                        </span>
                                                    </span>
                                                ))
                                            ) : (
                                                <span className="text-xs text-muted-foreground">
                                                    No PDF Generated
                                                </span>
                                            )}
                                        </div>
                                    </div>

                                    {group.latest_run && (
                                        <Button
                                            size="sm"
                                            className="shrink-0 self-start rounded-full px-4 sm:self-center"
                                            onClick={() =>
                                                router.visit(
                                                    `/clients/${group.client_id}/reports/runs/${group.latest_run?.id}`,
                                                )
                                            }
                                        >
                                            View Report
                                            <ArrowRight className="size-3.5" />
                                        </Button>
                                    )}
                                </div>
                            ))
                        )}
                    </CardContent>
                </Card>
            </div>
        </WorkspacePage>
    );
}
