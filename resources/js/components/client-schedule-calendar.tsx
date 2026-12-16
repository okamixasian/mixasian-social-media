import { Facebook, Instagram, Plus } from 'lucide-react';
import { useState } from 'react';
import type { ComponentProps } from 'react';
import { ClientAgendaRows } from '@/components/client-agenda-list';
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
    calendarDates,
    fullDate,
    weekdays,
} from '@/lib/calendar';
import { cn } from '@/lib/utils';
import type {
    ClientAgenda,
    ClientDraft,
    MetaSummary,
    Slot,
} from '@/types/client-content';

type CalendarDay = {
    date: string;
    number: number;
    inPeriod: boolean;
    slots: Slot[];
};

type CalendarActions = {
    onSlot: (slot: string) => void;
    onPreview: (draft: ClientDraft) => void;
};

type CalendarViewProps = CalendarActions & {
    days: CalendarDay[];
    today: string;
    selectedDate: string;
    onDay: (date: string) => void;
};

const weekdayNames = [
    'Senin',
    'Selasa',
    'Rabu',
    'Kamis',
    'Jumat',
    'Sabtu',
    'Minggu',
];
const weekColumns = 'grid grid-cols-[2.75rem_repeat(7,minmax(0,1fr))]';
const hourHeight = 120;
const contentHeight = 59;
const openHeight = 35;
const moreHeight = 18;
const monthPreviewLimit = 2;

function calendarDays(
    agenda: ClientAgenda,
    showOpenSlots: boolean,
): CalendarDay[] {
    const byDate = new Map(agenda.days.map(({ date, slots }) => [date, slots]));

    return calendarDates(agenda.start, agenda.end).map((day) => ({
        ...day,
        slots: (byDate.get(day.date) ?? []).filter(
            (slot) => slot.content || (showOpenSlots && slot.available),
        ),
    }));
}

function minutesAt(time: string) {
    return Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));
}

function timelineBlocks(slots: Slot[], startHour: number) {
    const blocks: { first: Slot; top: number; more: number }[] = [];

    for (const slot of slots) {
        const top = (minutesAt(slot.time) - startHour * 60) * (hourHeight / 60);
        const previous = blocks.at(-1);
        if (previous) {
            const height =
                (previous.first.content ? contentHeight : openHeight) +
                (previous.more > 0 ? moreHeight : 0);
            if (top < previous.top + height + 4) {
                previous.more++;
                continue;
            }
        }

        blocks.push({ first: slot, top, more: 0 });
    }

    return blocks;
}

export function ClientScheduleCalendar({
    agenda,
    connection,
    canSchedule,
    choosingDraft,
    onSlot,
    onPreview,
    readOnly = false,
    onDateChange,
}: CalendarActions & {
    agenda: ClientAgenda;
    connection: MetaSummary | null;
    canSchedule: boolean;
    choosingDraft: boolean;
    readOnly?: boolean;
    onDateChange: (date: string) => void;
}) {
    const [openDate, setOpenDate] = useState<string | null>(null);
    const days = calendarDays(agenda, canSchedule && !readOnly);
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
                onSlot={onSlot}
            />
            {!hasEntries && (
                <p className="rounded-lg border border-dashed bg-card p-4 text-center text-sm text-muted-foreground">
                    {agenda.view === 'month'
                        ? 'Belum ada konten atau slot tersedia pada bulan ini.'
                        : 'Belum ada konten atau slot tersedia pada minggu ini.'}
                </p>
            )}
            {dayDetails && (
                <CalendarDayDialog
                    day={dayDetails}
                    connection={connection}
                    choosingDraft={choosingDraft}
                    readOnly={readOnly}
                    onClose={() => setOpenDate(null)}
                    onPreview={(draft) => {
                        setOpenDate(null);
                        onPreview(draft);
                    }}
                    onSlot={(slot) => {
                        setOpenDate(null);
                        onSlot(slot);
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
        agenda.days.map(({ date, slots }) => [
            date,
            slots.filter((slot) => slot.content).length,
        ]),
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
            aria-label={'Lihat jadwal ' + label}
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
    onSlot,
    onPreview,
}: CalendarViewProps) {
    const times = days.flatMap((day) =>
        day.slots.map(({ time }) => minutesAt(time)),
    );
    const startHour = times.length
        ? Math.max(0, Math.floor(Math.min(...times) / 60) - 1)
        : 8;
    const lastHour = Math.min(
        23,
        Math.max(17, startHour + 4, Math.floor(Math.max(...times) / 60)),
    );
    const hours = Array.from(
        { length: lastHour - startHour + 1 },
        (_, index) => index + startHour,
    );

    return (
        <section
            data-week-timeline=""
            aria-label="Kalender mingguan"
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
            <div
                className={weekColumns}
                style={{
                    height:
                        hours.length * hourHeight + contentHeight + moreHeight,
                }}
            >
                <div className="relative text-right text-[10px] text-muted-foreground tabular-nums">
                    {hours.map((hour, index) => (
                        <time
                            key={hour}
                            className="absolute right-1.5 pt-1"
                            style={{ top: index * hourHeight }}
                        >
                            {String(hour).padStart(2, '0')}:00
                        </time>
                    ))}
                </div>
                {days.map((day) => (
                    <div
                        key={day.date}
                        className={cn(
                            'relative min-w-0 border-l',
                            day.date === today && 'bg-primary/5',
                        )}
                        role="group"
                        aria-label={fullDate.format(calendarDate(day.date))}
                    >
                        {hours.map((hour, index) => (
                            <div
                                key={hour}
                                aria-hidden="true"
                                className="absolute inset-x-0 border-t first:border-t-0"
                                style={{ top: index * hourHeight }}
                            />
                        ))}
                        {timelineBlocks(day.slots, startHour).map(
                            ({ first, top, more }) => (
                                <div
                                    key={first.slot}
                                    className="absolute inset-x-0.5 min-w-0"
                                    style={{ top: top + 2 }}
                                >
                                    <CalendarSlot
                                        slot={first}
                                        mode="timeline"
                                        onSlot={onSlot}
                                        onPreview={onPreview}
                                    />
                                    {more > 0 && (
                                        <Button
                                            variant="ghost"
                                            type="button"
                                            className="h-[18px] w-full min-w-0 px-0.5 text-[10px]"
                                            aria-label={
                                                'Lihat semua jadwal ' +
                                                fullDate.format(
                                                    calendarDate(day.date),
                                                )
                                            }
                                            onClick={() => onDay(day.date)}
                                        >
                                            +{more} lagi
                                        </Button>
                                    )}
                                </div>
                            ),
                        )}
                    </div>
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
    onSlot,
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
                    const content = day.slots.filter((slot) => slot.content);
                    const open = day.slots.length - content.length;
                    const more = content.length - monthPreviewLimit;

                    return (
                        <div
                            key={day.date}
                            className={cn(
                                'grid min-h-24 min-w-0 content-start gap-0.5 bg-card p-1',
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
                            {content.slice(0, monthPreviewLimit).map((slot) => (
                                <CalendarSlot
                                    key={slot.slot}
                                    slot={slot}
                                    mode="month"
                                    onSlot={onSlot}
                                    onPreview={onPreview}
                                />
                            ))}
                            {(more > 0 || open > 0) && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    className="h-auto w-full justify-start px-0.5 py-1 text-left text-[10px] leading-tight whitespace-normal text-muted-foreground"
                                    onClick={() => onDay(day.date)}
                                >
                                    {more > 0
                                        ? '+' + more + ' konten'
                                        : open + ' slot'}
                                </Button>
                            )}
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
                    <DialogDescription>Jam tayang dalam WITA</DialogDescription>
                </DialogHeader>
                {day.slots.length > 0 ? (
                    <ClientAgendaRows slots={day.slots} {...rowActions} />
                ) : (
                    <p className="rounded-md border border-dashed p-3 text-sm text-muted-foreground">
                        Belum ada konten atau slot tersedia pada tanggal ini.
                    </p>
                )}
            </DialogContent>
        </Dialog>
    );
}

function CalendarSlot({
    slot,
    mode,
    onSlot,
    onPreview,
}: CalendarActions & { slot: Slot; mode: 'timeline' | 'month' }) {
    const { content, time } = slot;
    const timeline = mode === 'timeline';
    const dateTime = slot.slot.replace(' ', 'T') + ':00+08:00';

    if (!content) {
        return (
            <Button
                type="button"
                variant="outline"
                aria-label={'Pilih slot ' + slot.slot + ' WITA'}
                onClick={() => onSlot(slot.slot)}
                className="h-[35px] w-full min-w-0 justify-start gap-1 border-dashed border-primary/40 bg-background px-0.5 py-1 text-[10px] text-primary shadow-none"
            >
                <Plus className="size-3 shrink-0" aria-hidden="true" />
                <time dateTime={dateTime} className="tabular-nums">
                    {time}
                </time>
                <span className="sr-only">Slot tersedia</span>
            </Button>
        );
    }

    return (
        <Button
            type="button"
            variant="outline"
            title={content.title}
            aria-label={[
                'Pratinjau ' + content.title,
                time + ' WITA',
                ...content.platforms.map((platform) =>
                    platform === 'facebook' ? 'Facebook' : 'Instagram',
                ),
                content.status.replaceAll('_', ' '),
            ].join(', ')}
            onClick={() => onPreview(content)}
            className={cn(
                'grid h-auto w-full min-w-0 grid-cols-1 justify-items-start gap-0.5 border-l-2 border-l-primary/70 bg-background px-0.5 py-1 text-left whitespace-normal shadow-none',
                timeline && 'h-[59px] overflow-hidden',
            )}
        >
            <div className="flex min-w-0 items-center gap-1 text-[9px] leading-3 text-muted-foreground">
                <time dateTime={dateTime} className="font-medium tabular-nums">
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
            <span className="line-clamp-1 min-w-0 text-[11px] leading-tight font-semibold wrap-anywhere">
                {content.title}
            </span>
            <ClientContentStatusBadge
                status={content.status}
                label={
                    content.status === 'partially_published'
                        ? 'Partial'
                        : undefined
                }
                className="justify-start rounded px-0.5 py-0 text-[9px] leading-3"
            />
        </Button>
    );
}
