import { CalendarDays } from 'lucide-react';
import { ScheduleCard } from '@/components/schedule-card';
import { cn } from '@/lib/utils';
import type { ScheduleDay } from '@/types/schedule';

export function ScheduleCalendar({
    days,
    today,
    filtered,
}: {
    days: ScheduleDay[];
    today: string;
    filtered: boolean;
}) {
    const hasItems = days.some((day) => day.items.length > 0);

    return (
        <section aria-label="Jadwal publikasi mingguan" className="@container">
            <div
                className={cn(
                    'grid min-w-0 gap-4 @min-[740px]:grid-cols-7 @min-[740px]:gap-0 @min-[740px]:rounded-lg @min-[740px]:border @min-[740px]:bg-card',
                    hasItems && '@min-[740px]:min-h-60',
                )}
            >
                {days.map((day) => {
                    const current = day.date === today;

                    return (
                        <section
                            key={day.date}
                            aria-labelledby={'schedule-day-' + day.date}
                            className={cn(
                                'min-w-0 rounded-lg border bg-card @min-[740px]:rounded-none @min-[740px]:border-y-0 @min-[740px]:border-r-0 @min-[740px]:bg-transparent @min-[740px]:first:border-l-0',
                                day.items.length === 0 &&
                                    'hidden @min-[740px]:block',
                                current &&
                                    'border-primary/30 @min-[740px]:bg-primary/5',
                            )}
                        >
                            <h2
                                id={'schedule-day-' + day.date}
                                className={cn(
                                    'flex items-center justify-between gap-2 rounded-t-lg border-b bg-muted/50 px-3 py-2.5 text-sm font-semibold @min-[740px]:flex-col @min-[740px]:items-start @min-[740px]:gap-0.5 @min-[740px]:rounded-none',
                                    current && 'bg-primary/10 text-primary',
                                )}
                            >
                                <span>{day.name}</span>
                                <time
                                    dateTime={day.date}
                                    aria-current={current ? 'date' : undefined}
                                    className={cn(
                                        'text-xs font-medium',
                                        !current && 'text-muted-foreground',
                                    )}
                                >
                                    {day.label}
                                </time>
                            </h2>
                            {day.items.length > 0 && (
                                <ol className="grid min-w-0 gap-2 p-2 @min-[740px]:gap-1.5 @min-[740px]:p-1.5">
                                    {day.items.map((item) => (
                                        <li key={item.id} className="min-w-0">
                                            <ScheduleCard item={item} />
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </section>
                    );
                })}
            </div>
            {!hasItems && (
                <div className="grid justify-items-center gap-2 rounded-lg border border-dashed bg-card px-4 py-8 text-center @min-[740px]:mt-4">
                    <CalendarDays
                        aria-hidden="true"
                        className="size-5 text-muted-foreground"
                    />
                    <p className="text-sm font-medium">
                        {filtered
                            ? 'Tidak ada jadwal yang cocok dengan filter.'
                            : 'Belum ada jadwal publikasi pada minggu ini.'}
                    </p>
                </div>
            )}
        </section>
    );
}
