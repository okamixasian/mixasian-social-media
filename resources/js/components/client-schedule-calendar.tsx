import { Facebook, Instagram } from 'lucide-react';
import { useState } from 'react';
import type { ComponentProps } from 'react';
import { ClientAgendaRows } from '@/components/client-agenda-list';
import { ClientContentMedia } from '@/components/client-content-preview';
import { ClientContentStatusBadge } from '@/components/client-content-status-badge';
import { CompactMonthCalendar } from '@/components/compact-month-calendar';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useIsMobile } from '@/hooks/use-mobile';
import {
    calendarDate,
    type CalendarDay,
    fullDate,
    scheduleCalendarDays,
    weekdays,
} from '@/lib/calendar';
import { formatWitaSlot } from '@/lib/client-content-time';
import { contentLabel, publicationSummary } from '@/lib/content-label';
import { cn } from '@/lib/utils';
import type {
    ClientAgenda,
    ClientDraft,
    MetaSummary,
    Slot,
} from '@/types/client-content';
import { platforms, weekdays as weekdayNames } from '@/types/client-content';

type CalendarActions = {
    onPreview: (draft: ClientDraft) => void;
};

type CalendarViewProps = CalendarActions & {
    days: CalendarDay[];
    today: string;
    selectedDate: string;
    onDay: (date: string) => void;
};

const platformIcons = { facebook: Facebook, instagram: Instagram };

export function ClientScheduleCalendar({
    agenda,
    connection,
    onPreview,
    readOnly = false,
    onDateChange,
}: CalendarActions & {
    agenda: ClientAgenda;
    connection: MetaSummary | null;
    readOnly?: boolean;
    onDateChange: (date: string) => void;
}) {
    const [openDate, setOpenDate] = useState<string | null>(null);
    const days = scheduleCalendarDays(agenda);
    const dayDetails = days.find(({ date }) => date === openDate);
    const hasEntries = days.some((day) => day.inPeriod && day.slots.length > 0);
    const CalendarView = agenda.view === 'month' ? MonthCalendar : WeekCalendar;

    return (
        <div className="grid min-w-0 gap-3">
            <CalendarView
                days={days}
                today={agenda.today}
                selectedDate={agenda.date}
                onDay={(date) => {
                    setOpenDate(date);
                    onDateChange(date);
                }}
                onPreview={onPreview}
            />
            {!hasEntries && (
                <p
                    className={cn(
                        'rounded-lg border border-dashed bg-card p-4 text-center text-sm text-muted-foreground',
                        agenda.view === 'week' &&
                            '@max-[50rem]/week:grid @max-[50rem]/week:min-h-[60dvh] @max-[50rem]/week:place-items-center',
                    )}
                >
                    {agenda.view === 'month'
                        ? 'Tidak ada konten terjadwal bulan ini.'
                        : 'Tidak ada konten terjadwal minggu ini.'}
                </p>
            )}
            {dayDetails && (
                <CalendarDayDialog
                    day={dayDetails}
                    connection={connection}
                    readOnly={readOnly}
                    onClose={() => setOpenDate(null)}
                    onPreview={(draft) => {
                        setOpenDate(null);
                        onPreview(draft);
                    }}
                />
            )}
        </div>
    );
}

export function ClientMobileScheduleCalendar({
    agenda,
    onDateChange,
}: {
    agenda: ClientAgenda;
    onDateChange: (date: string) => void;
}) {
    const counts = Object.fromEntries(
        agenda.days.map(({ date, slots }) => [date, slots.length]),
    );

    return (
        <CompactMonthCalendar
            month={agenda}
            counts={counts}
            onDateChange={onDateChange}
        />
    );
}

function CalendarDateButton({
    day,
    today,
    selectedDate,
    onClick,
}: {
    day: CalendarDay;
    today: string;
    selectedDate: string;
    onClick: () => void;
}) {
    const current = day.date === today;
    const label = fullDate.format(calendarDate(day.date));

    return (
        <Button
            type="button"
            variant={
                day.date === selectedDate
                    ? 'default'
                    : current
                      ? 'secondary'
                      : 'ghost'
            }
            size="icon"
            aria-label={'Lihat jadwal untuk ' + label}
            aria-current={current ? 'date' : undefined}
            aria-pressed={day.date === selectedDate}
            onClick={onClick}
            className="size-7 rounded-full text-xs tabular-nums"
        >
            <time dateTime={day.date}>{day.number}</time>
        </Button>
    );
}

function WeekCalendar({
    days,
    today,
    selectedDate,
    onDay,
    onPreview,
}: CalendarViewProps) {
    const isMobile = useIsMobile();
    const hasEntries = days.some((day) => day.slots.length > 0);

    return (
        <section
            aria-label="Kalender mingguan"
            className="grid min-w-0 grid-cols-1 @min-[50rem]/week:grid-cols-7 @min-[50rem]/week:divide-x @min-[50rem]/week:rounded-lg @min-[50rem]/week:border @min-[50rem]/week:bg-card"
        >
            {days.map((day, index) => {
                const selected = day.date === selectedDate;
                if (isMobile && !selected) return null;

                return (
                    <section
                        key={day.date}
                        aria-label={fullDate.format(calendarDate(day.date))}
                        className={cn(
                            'min-w-0 first:rounded-l-lg last:rounded-r-lg @min-[50rem]/week:block',
                            !selected && 'hidden',
                            selected && '@min-[50rem]/week:bg-primary/5',
                        )}
                    >
                        <header className="hidden items-center justify-center gap-1.5 border-b py-2 @min-[50rem]/week:flex">
                            <abbr
                                title={weekdayNames[index]}
                                className="text-[11px] font-medium text-muted-foreground no-underline"
                            >
                                {weekdays[index]}
                            </abbr>
                            <CalendarDateButton
                                day={day}
                                today={today}
                                selectedDate={selectedDate}
                                onClick={() => onDay(day.date)}
                            />
                        </header>
                        <WeekDaySlots
                            slots={day.slots}
                            onPreview={onPreview}
                            showEmpty={hasEntries}
                        />
                    </section>
                );
            })}
        </section>
    );
}

function WeekDaySlots({
    slots,
    onPreview,
    showEmpty,
}: CalendarActions & { slots: Slot[]; showEmpty: boolean }) {
    if (!slots.length) {
        return showEmpty ? (
            <p className="rounded-lg border border-dashed bg-card p-4 text-center text-sm text-muted-foreground @min-[50rem]/week:hidden">
                Tidak ada konten terjadwal pada hari ini.
            </p>
        ) : null;
    }

    return (
        <ol className="grid min-w-0 gap-2 @min-[50rem]/week:gap-1.5 @min-[50rem]/week:p-1.5">
            {slots.map((slot) => (
                <li key={slot.content.id} className="@container min-w-0">
                    <WeekContentCard slot={slot} onPreview={onPreview} />
                </li>
            ))}
        </ol>
    );
}

function WeekStatus({ status }: { status: string }) {
    return (
        <ClientContentStatusBadge
            status={status}
            className="min-w-0 shrink rounded px-1 py-0.5 text-center text-[10px] leading-tight wrap-anywhere whitespace-normal @min-[12rem]:px-2 @min-[12rem]:text-xs"
        />
    );
}

function WeekContentCard({
    slot,
    onPreview,
}: CalendarActions & { slot: Slot }) {
    const { content, time } = slot;
    const { status, targets } = publicationSummary(content);
    const label = contentLabel(content);

    return (
        <Button
            type="button"
            variant="outline"
            title={label}
            onClick={() => onPreview(content)}
            className="grid h-auto w-full min-w-0 grid-cols-1 gap-1 rounded-lg bg-background px-1.5 py-1 text-left whitespace-normal shadow-xs hover:border-primary/50 focus-visible:ring-2 focus-visible:ring-primary @min-[12rem]:gap-1.5 @min-[12rem]:px-3 @min-[12rem]:py-2"
        >
            <span className="sr-only">Pratinjau {label}. </span>
            <span className="flex min-w-0 flex-wrap items-center justify-between gap-1">
                <time
                    dateTime={slot.slot.replace(' ', 'T') + ':00+08:00'}
                    aria-label={formatWitaSlot(slot.slot)}
                    className="text-xs font-semibold whitespace-nowrap tabular-nums @min-[12rem]:text-sm"
                >
                    {time}{' '}
                    <span className="text-[10px] font-medium text-muted-foreground @min-[12rem]:text-xs">
                        WITA
                    </span>
                </time>
                {status && <WeekStatus status={status} />}
            </span>
            <ClientContentMedia
                format={content.format}
                files={content.media}
                cover={content.format === 'reels' ? content.coverUrl : null}
                layout="calendar"
                className="aspect-[3/2]"
            />
            <span
                className={cn(
                    'flex min-w-0 gap-1.5 text-xs',
                    status ? 'flex-wrap items-center gap-x-3' : 'flex-col',
                )}
            >
                {platforms.map(({ key, label }) => {
                    const target = targets.find(
                        ({ platform }) => platform === key,
                    );
                    if (!target) return null;
                    const Icon = platformIcons[key];

                    return (
                        <span
                            key={key}
                            title={label}
                            className="flex min-w-0 items-center gap-1"
                        >
                            <Icon
                                className="size-3.5 shrink-0 text-muted-foreground @min-[12rem]:size-4"
                                aria-hidden="true"
                            />
                            <span className="sr-only @min-[15rem]:not-sr-only">
                                {label}
                            </span>
                            {!status && target.status && (
                                <WeekStatus status={target.status} />
                            )}
                        </span>
                    );
                })}
            </span>
        </Button>
    );
}

function MonthCalendar({
    days,
    today,
    selectedDate,
    onDay,
    onPreview,
}: CalendarViewProps) {
    return (
        <section
            aria-label="Kalender bulanan"
            className="overflow-hidden rounded-lg border bg-card"
        >
            <div className="grid grid-cols-7 border-b bg-muted/40">
                {weekdays.map((weekday, index) => (
                    <span
                        key={weekday}
                        className="py-2 text-center text-xs font-medium text-muted-foreground"
                    >
                        <abbr
                            title={weekdayNames[index]}
                            className="no-underline"
                        >
                            {weekday}
                        </abbr>
                    </span>
                ))}
            </div>
            <div className="grid grid-cols-7 gap-px bg-border">
                {days.map((day) => {
                    return (
                        <div
                            key={day.date}
                            className={cn(
                                '@container grid min-h-24 min-w-0 grid-cols-1 content-start gap-0.5 bg-card p-1',
                                !day.inPeriod &&
                                    'bg-muted/70 text-muted-foreground',
                                day.date === today && 'bg-primary/5',
                            )}
                        >
                            <CalendarDateButton
                                day={day}
                                today={today}
                                selectedDate={selectedDate}
                                onClick={() => onDay(day.date)}
                            />
                            {day.slots.map((slot) => (
                                <CalendarSlot
                                    key={slot.content.id}
                                    slot={slot}
                                    onPreview={onPreview}
                                />
                            ))}
                        </div>
                    );
                })}
            </div>
        </section>
    );
}

function CalendarDayDialog({
    day,
    onClose,
    ...rowActions
}: Omit<ComponentProps<typeof ClientAgendaRows>, 'slots'> & {
    day: CalendarDay;
    onClose: () => void;
}) {
    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[85vh] min-w-0 overflow-y-auto sm:max-w-2xl">
                <DialogHeader className="pr-7">
                    <DialogTitle>
                        {fullDate.format(calendarDate(day.date))}
                    </DialogTitle>
                    <DialogDescription>
                        Seluruh waktu dalam WITA.
                    </DialogDescription>
                </DialogHeader>
                {day.slots.length > 0 ? (
                    <ClientAgendaRows slots={day.slots} {...rowActions} />
                ) : (
                    <p className="rounded-md border border-dashed p-3 text-sm text-muted-foreground">
                        Tidak ada konten terjadwal pada tanggal ini.
                    </p>
                )}
            </DialogContent>
        </Dialog>
    );
}

function CalendarSlot({ slot, onPreview }: CalendarActions & { slot: Slot }) {
    const { content, time } = slot;
    const dateTime = slot.slot.replace(' ', 'T') + ':00+08:00';

    const label = contentLabel(content);

    return (
        <Button
            type="button"
            variant="outline"
            title={label}
            aria-label={[
                'Pratinjau ' + label,
                formatWitaSlot(slot.slot),
                ...content.platforms.map((platform) =>
                    platform === 'facebook' ? 'Facebook' : 'Instagram',
                ),
                content.status.replaceAll('_', ' '),
            ].join(', ')}
            onClick={() => onPreview(content)}
            className="grid h-auto w-full min-w-0 grid-cols-1 justify-items-start gap-x-1 gap-y-0.5 border-l-2 border-l-primary/70 bg-background px-1 py-1 text-left whitespace-normal shadow-none @min-[4.5rem]:grid-cols-[2rem_minmax(0,1fr)] @min-[7.25rem]:grid-cols-[2.25rem_minmax(0,1fr)]"
        >
            <div className="w-full max-w-9 self-center @min-[7.25rem]:row-span-3">
                <ClientContentMedia
                    format={content.format}
                    files={content.media}
                    cover={content.coverUrl}
                    layout="thumbnail"
                />
            </div>
            <div className="flex min-w-0 flex-wrap items-center gap-x-1 gap-y-0.5 text-[10px] leading-3 text-muted-foreground">
                <time
                    dateTime={dateTime}
                    className="font-medium whitespace-nowrap tabular-nums"
                >
                    {time}
                </time>
                {content.platforms.includes('facebook') && (
                    <Facebook
                        className="size-2.5 shrink-0"
                        aria-label="Facebook"
                    />
                )}
                {content.platforms.includes('instagram') && (
                    <Instagram
                        className="size-2.5 shrink-0"
                        aria-label="Instagram"
                    />
                )}
            </div>
            <span className="col-span-full w-full min-w-0 truncate text-[11px] leading-tight font-semibold @min-[7.25rem]:col-span-1">
                {label}
            </span>
            <ClientContentStatusBadge
                status={content.status}
                label={
                    content.status === 'partially_published'
                        ? 'Partial'
                        : undefined
                }
                className="col-span-full min-w-0 justify-start rounded px-0.5 py-0 text-[9px] leading-3 wrap-anywhere whitespace-normal @min-[7.25rem]:col-span-1"
            />
        </Button>
    );
}
