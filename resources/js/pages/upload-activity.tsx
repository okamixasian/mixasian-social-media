import { Link, router } from '@inertiajs/react';
import { Building2, CloudUpload, UserRound } from 'lucide-react';
import { contentLabel } from '@/lib/content-label';
import { CompactMonthCalendar } from '@/components/compact-month-calendar';
import type { CalendarMonth } from '@/components/compact-month-calendar';
import { Badge } from '@/components/ui/badge';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    WorkspacePage,
    WorkspacePagination,
} from '@/components/workspace-page';
import type { PageData } from '@/components/workspace-page';
import { calendarDate, fullDate } from '@/lib/calendar';
import { uploadActivity } from '@/routes';
import { formats } from '@/types/client-content';
import type { ContentFormat } from '@/types/client-content';

type FilterOption = { id: number; name: string };
type VideoUpload = {
    id: number;
    time: string;
    uploadedAt: string;
    clientName: string;
    uploaderName: string;
    caption: string | null;
    format: ContentFormat;
    detailsUrl: string | null;
};

type Props = {
    calendar: CalendarMonth;
    counts: Record<string, number>;
    uploads: PageData<VideoUpload>;
    clients: FilterOption[];
    uploaders: FilterOption[];
    filters: {
        client: number | null;
        uploader: number | null;
        format: ContentFormat | null;
    };
};

export default function UploadActivity({
    calendar,
    counts,
    uploads,
    clients,
    uploaders,
    filters,
}: Props) {
    function navigate(changes: Partial<Props['filters']> & { date?: string }) {
        const { date, client, uploader, format } = {
            date: calendar.date,
            ...filters,
            ...changes,
        };

        router.get(
            uploadActivity.url({
                query: {
                    date,
                    client: client ?? undefined,
                    uploader: uploader ?? undefined,
                    format: format ?? undefined,
                },
            }),
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );
    }

    const total = Object.entries(counts).reduce(
        (sum, [date, count]) =>
            date >= calendar.start && date <= calendar.end ? sum + count : sum,
        0,
    );

    return (
        <WorkspacePage
            title="Upload Activity"
            subtitle={total + ' konten · ' + calendar.label + ' · WITA'}
            action={
                <div className="grid w-full min-w-0 grid-cols-3 gap-2 sm:w-[32rem]">
                    <ActivityFilter
                        id="upload-client"
                        label="Client"
                        value={filters.client}
                        options={clients}
                        onChange={(client) => navigate({ client })}
                    />
                    <ActivityFilter
                        id="upload-uploader"
                        label="Uploader"
                        value={filters.uploader}
                        options={uploaders}
                        onChange={(uploader) => navigate({ uploader })}
                    />
                    <div className="grid min-w-0 gap-1.5">
                        <Label htmlFor="upload-format">Format</Label>
                        <Select
                            value={filters.format ?? 'all'}
                            onValueChange={(next) =>
                                navigate({
                                    format:
                                        next === 'all'
                                            ? null
                                            : (next as ContentFormat),
                                })
                            }
                        >
                            <SelectTrigger
                                id="upload-format"
                                className="w-full min-w-0 bg-card [&>[data-slot=select-value]]:block [&>[data-slot=select-value]]:truncate"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent align="end">
                                <SelectItem value="all">All</SelectItem>
                                <SelectItem value="feed">Feed</SelectItem>
                                <SelectItem value="reels">Reels</SelectItem>
                                <SelectItem value="story">Story</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>
            }
        >
            <div className="@container">
                <div className="grid min-w-0 items-start gap-4 @min-[740px]:grid-cols-[minmax(20rem,39%)_minmax(0,1fr)]">
                    <CompactMonthCalendar
                        month={calendar}
                        counts={counts}
                        countLabel="konten"
                        onDateChange={(date) => navigate({ date })}
                    />
                    <section
                        aria-labelledby="uploads-heading"
                        className="min-w-0 rounded-lg border bg-card"
                    >
                        <header className="flex flex-wrap items-center justify-between gap-2 border-b p-4">
                            <h2
                                id="uploads-heading"
                                className="text-sm font-semibold sm:text-base"
                            >
                                {fullDate.format(calendarDate(calendar.date))}
                            </h2>
                            <Badge variant="secondary" aria-live="polite">
                                {uploads.total} konten
                            </Badge>
                        </header>
                        {uploads.total === 0 ? (
                            <div
                                role="status"
                                className="grid justify-items-center gap-3 px-5 py-10 text-center text-sm text-muted-foreground"
                            >
                                <CloudUpload
                                    className="size-7"
                                    aria-hidden="true"
                                />
                                {filters.client ||
                                filters.uploader ||
                                filters.format
                                    ? 'No uploads match the selected filters on this date.'
                                    : 'No content uploaded on this date.'}
                            </div>
                        ) : (
                            <ol className="divide-y">
                                {uploads.data.map((upload) => (
                                    <UploadRow
                                        key={upload.id}
                                        upload={upload}
                                    />
                                ))}
                            </ol>
                        )}
                        {uploads.last_page > 1 && (
                            <WorkspacePagination page={uploads} />
                        )}
                    </section>
                </div>
            </div>
        </WorkspacePage>
    );
}

UploadActivity.layout = { showDesktopHeader: false };

function ActivityFilter({
    id,
    label,
    value,
    options,
    onChange,
}: {
    id: string;
    label: string;
    value: number | null;
    options: FilterOption[];
    onChange: (value: number | null) => void;
}) {
    return (
        <div className="grid min-w-0 gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <Select
                value={value?.toString() ?? 'all'}
                onValueChange={(next) =>
                    onChange(next === 'all' ? null : Number(next))
                }
            >
                <SelectTrigger
                    id={id}
                    className="w-full min-w-0 bg-card [&>[data-slot=select-value]]:block [&>[data-slot=select-value]]:truncate"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent align="end" className="max-w-[85vw] sm:max-w-96">
                    <SelectItem value="all">Semua</SelectItem>
                    {options.map((option) => (
                        <SelectItem
                            key={option.id}
                            value={String(option.id)}
                            className="wrap-anywhere whitespace-normal"
                        >
                            {option.name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}

function UploadRow({ upload }: { upload: VideoUpload }) {
    return (
        <li className="flex min-w-0 items-start gap-3 px-3 py-4 sm:gap-4 sm:px-4">
            <time
                dateTime={upload.uploadedAt}
                className="grid shrink-0 gap-0.5 text-sm font-semibold tabular-nums"
            >
                {upload.time}
                <span className="text-[10px] font-medium tracking-wide text-muted-foreground">
                    WITA
                </span>
            </time>
            <div className="grid min-w-0 flex-1 gap-2">
                <div className="flex items-start justify-between gap-2">
                    <h3 className="min-w-0 text-sm leading-5 font-semibold wrap-anywhere">
                        {upload.detailsUrl ? (
                            <Link
                                href={upload.detailsUrl}
                                className="-my-1 block rounded-sm py-1 text-primary underline decoration-primary/30 underline-offset-4 hover:decoration-current focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                {contentLabel(upload)}
                            </Link>
                        ) : (
                            contentLabel(upload)
                        )}
                    </h3>
                    <Badge variant="outline">
                        {formats[upload.format].label}
                    </Badge>
                </div>
                <div className="flex min-w-0 flex-wrap gap-x-4 gap-y-1 text-xs leading-5 text-muted-foreground">
                    <span className="flex min-w-0 items-start gap-1.5 wrap-anywhere">
                        <UserRound
                            className="mt-0.5 size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        <span className="sr-only">Pengunggah </span>
                        {upload.uploaderName}
                    </span>
                    <span className="flex min-w-0 items-start gap-1.5 wrap-anywhere">
                        <Building2
                            className="mt-0.5 size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        <span className="sr-only">Klien </span>
                        {upload.clientName}
                    </span>
                </div>
            </div>
        </li>
    );
}
