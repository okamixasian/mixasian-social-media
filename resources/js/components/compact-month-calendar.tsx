import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    calendarDate,
    calendarDates,
    fullDate,
    weekdays,
} from '@/lib/calendar';
import { cn } from '@/lib/utils';

export type CalendarMonth = {
    start: string;
    end: string;
    label: string;
    date: string;
    today: string;
    previous: string;
    next: string;
};

export function CompactMonthCalendar({
    month,
    counts,
    countLabel,
    onDateChange,
    onMonthChange = onDateChange,
    range,
}: {
    month: CalendarMonth;
    counts: Record<string, number>;
    countLabel?: string;
    onMonthChange?: (date: string) => void;
    range?: { start: string; end: string };
    onDateChange: (date: string) => void;
}) {
    const days = calendarDates(month.start, month.end);

    return (
        <section
            aria-label="Kalender bulanan"
            className="grid min-w-0 gap-2 rounded-lg border bg-card p-2 sm:p-3"
        >
            <div className="flex flex-wrap items-center justify-between gap-1">
                <h2 className="text-sm font-semibold sm:text-base">
                    {month.label}
                </h2>
                <div className="flex items-center gap-0.5">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="size-8"
                        aria-label="Bulan sebelumnya"
                        onClick={() => onMonthChange(month.previous)}
                    >
                        <ChevronLeft aria-hidden="true" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => onMonthChange(month.today)}
                    >
                        Hari Ini
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="size-8"
                        aria-label="Bulan berikutnya"
                        onClick={() => onMonthChange(month.next)}
                    >
                        <ChevronRight aria-hidden="true" />
                    </Button>
                </div>
            </div>
            <div
                className="grid grid-cols-7 text-center text-xs font-medium text-muted-foreground"
                aria-hidden="true"
            >
                {weekdays.map((day) => (
                    <span key={day} className="py-1">
                        {day}
                    </span>
                ))}
            </div>
            <ol
                aria-label="Tanggal dalam kalender"
                className="grid grid-cols-7 gap-0.5"
            >
                {days.map((day) => {
                    const current = day.date === month.today;
                    const selected = range
                        ? day.date === range.start || day.date === range.end
                        : day.date === month.date;
                    const inRange =
                        range && range.start < day.date && day.date < range.end;
                    const count = counts[day.date] ?? 0;
                    const description = countLabel
                        ? ', ' + count + ' ' + countLabel
                        : count > 0
                          ? ', ada konten'
                          : '';

                    return (
                        <li key={day.date} className="min-w-0">
                            <Button
                                type="button"
                                size="sm"
                                variant={
                                    selected
                                        ? 'default'
                                        : current
                                          ? 'secondary'
                                          : 'ghost'
                                }
                                className={cn(
                                    'grid h-10 w-full min-w-0 content-center justify-items-center gap-1 px-0.5 tabular-nums',
                                    inRange && 'bg-primary/10 text-foreground',
                                    countLabel && 'h-12 gap-0.5 py-1 sm:h-14',
                                    !day.inPeriod &&
                                        !selected &&
                                        'text-muted-foreground',
                                )}
                                aria-label={
                                    fullDate.format(calendarDate(day.date)) +
                                    description
                                }
                                aria-current={current ? 'date' : undefined}
                                aria-pressed={selected || !!inRange}
                                disabled={!!range && day.date < month.today}
                                onClick={() => onDateChange(day.date)}
                            >
                                <time dateTime={day.date}>{day.number}</time>
                                {range ? null : countLabel ? (
                                    <span
                                        aria-hidden="true"
                                        className={cn(
                                            'min-w-5 rounded-full px-1 text-[11px] leading-4 font-semibold',
                                            selected
                                                ? 'bg-primary-foreground/15'
                                                : count > 0
                                                  ? 'bg-primary/10 text-primary'
                                                  : 'font-normal text-muted-foreground',
                                        )}
                                    >
                                        {count}
                                    </span>
                                ) : (
                                    <span
                                        aria-hidden="true"
                                        className={cn(
                                            'size-1 rounded-full bg-current',
                                            count === 0 && 'invisible',
                                        )}
                                    />
                                )}
                            </Button>
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}
