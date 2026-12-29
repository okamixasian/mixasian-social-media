import { Facebook, Instagram } from 'lucide-react';
import { Fragment, useState } from 'react';
import type { ComponentProps } from 'react';
import { ClientAgendaRows } from '@/components/client-agenda-list';
import { ClientContentMedia } from '@/components/client-content-preview';
import { CompactMonthCalendar } from '@/components/compact-month-calendar';
import { ClientContentStatusBadge } from '@/components/client-content-status-badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    calendarDate,
    type CalendarDay,
    fullDate,
    scheduleCalendarDays,
    weekdays,
    weekHourRows,
} from '@/lib/calendar';
import { formatWitaSlot } from '@/lib/client-content-time';
import { weekdays as weekdayNames } from '@/types/client-content';
import { cn } from '@/lib/utils';
import type {
    ClientAgenda,
    ClientDraft,
    MetaSummary,
    Slot,
} from '@/types/client-content';

type CalendarActions = {
    onPreview: (draft: ClientDraft) => void;
};

type CalendarViewProps = CalendarActions & {
    days: CalendarDay[];
    today: string;
    selectedDate: string;
    onDay: (date: string) => void;
};

const weekColumns = 'grid grid-cols-[2.75rem_repeat(7,minmax(0,1fr))]';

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
                <p className="rounded-lg border border-dashed bg-card p-4 text-center text-sm text-muted-foreground">
                    {agenda.view === 'month'
                        ? 'No content scheduled this month.'
                        : 'No content scheduled this week.'}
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
            aria-label={'View schedule for ' + label}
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
    const rows = weekHourRows(days);

    return (
        <section
            data-week-timeline=""
            aria-label="Weekly calendar"
            className="max-h-[min(72vh,46rem)] min-w-0 overflow-y-auto rounded-lg border bg-card"
        >
            <div
                className={cn(
                    weekColumns,
                    'sticky top-0 z-10 border-b bg-card',
                )}
            >
                <span className="self-end px-1 pb-2 text-center text-[10px] font-medium text-muted-foreground">
                    WITA
                </span>
                {days.map((day, index) => (
                    <div
                        key={day.date}
                        className={cn(
                            'grid min-w-0 justify-items-center gap-1 border-l py-1.5',
                            day.date === today && 'bg-primary/5',
                        )}
                    >
                        <span className="text-[11px] font-medium text-muted-foreground">
                            <abbr
                                title={weekdayNames[index]}
                                className="no-underline"
                            >
                                {weekdays[index]}
                            </abbr>
                        </span>
                        <CalendarDateButton
                            day={day}
                            today={today}
                            selectedDate={selectedDate}
                            onClick={() => onDay(day.date)}
                        />
                    </div>
                ))}
            </div>
            <div className={cn(weekColumns, 'auto-rows-[minmax(120px,auto)]')}>
                {rows.map(({ hour, cells }) => (
                    <Fragment key={hour}>
                        <time className="border-b pt-1 pr-1.5 text-right text-[10px] text-muted-foreground tabular-nums">
                            {String(hour).padStart(2, '0')}:00
                        </time>
                        {cells.map(({ date, slots }) => (
                            <div
                                key={date}
                                className={cn(
                                    '@container grid min-w-0 grid-cols-1 content-start gap-1 border-b border-l p-0.5',
                                    date === today && 'bg-primary/5',
                                )}
                            >
                                {slots.map((slot) => (
                                    <CalendarSlot
                                        key={slot.content.id}
                                        slot={slot}
                                        onPreview={onPreview}
                                    />
                                ))}
                            </div>
                        ))}
                    </Fragment>
                ))}
            </div>
        </section>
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
            aria-label="Monthly calendar"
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
                        All times are in WITA.
                    </DialogDescription>
                </DialogHeader>
                {day.slots.length > 0 ? (
                    <ClientAgendaRows slots={day.slots} {...rowActions} />
                ) : (
                    <p className="rounded-md border border-dashed p-3 text-sm text-muted-foreground">
                        No content scheduled on this date.
                    </p>
                )}
            </DialogContent>
        </Dialog>
    );
}

function CalendarSlot({ slot, onPreview }: CalendarActions & { slot: Slot }) {
    const { content, time } = slot;
    const dateTime = slot.slot.replace(' ', 'T') + ':00+08:00';

    const title = content.title.trim() || 'Untitled item';

    return (
        <Button
            type="button"
            variant="outline"
            title={title}
            aria-label={[
                'Preview ' + title,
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
                {title}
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
