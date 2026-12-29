import { ChevronDown, ChevronLeft, ChevronRight } from 'lucide-react';
import { useRef, useState } from 'react';
import type { TouchEvent } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { calendarDate, fullDate } from '@/lib/calendar';
import { cn } from '@/lib/utils';
import type { ClientAgenda } from '@/types/client-content';

const monthLabel = new Intl.DateTimeFormat('en-GB', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});
const weekdayLabel = new Intl.DateTimeFormat('en-GB', {
    weekday: 'short',
    timeZone: 'UTC',
});

type ClientMobileAgendaNavigationProps = {
    days: ClientAgenda['days'];
    date: string;
    today: string;
    onDateChange: (date: string) => void;
};

function addDays(date: Date, days: number): Date {
    const result = new Date(date);
    result.setUTCDate(result.getUTCDate() + days);

    return result;
}

function isoDate(date: Date): string {
    return date.toISOString().slice(0, 10);
}

export function ClientMobileAgendaNavigation({
    days,
    date,
    today,
    onDateChange,
}: ClientMobileAgendaNavigationProps) {
    const [pickerOpen, setPickerOpen] = useState(false);
    const [jumpDate, setJumpDate] = useState(date);
    const swipeStart = useRef<{ x: number; y: number } | null>(null);
    const selectedDate = calendarDate(date);
    const monday = addDays(selectedDate, -((selectedDate.getUTCDay() + 6) % 7));
    const daysWithContent = new Set(
        days.filter((day) => day.slots.length > 0).map((day) => day.date),
    );
    function moveWeek(direction: -1 | 1) {
        onDateChange(isoDate(addDays(selectedDate, direction * 7)));
    }

    function handleTouchStart(event: TouchEvent<HTMLElement>) {
        const touch = event.touches[0];
        swipeStart.current =
            event.touches.length === 1
                ? { x: touch.clientX, y: touch.clientY }
                : null;
    }

    function handleTouchEnd(event: TouchEvent<HTMLElement>) {
        const start = swipeStart.current;
        swipeStart.current = null;

        if (!start || event.touches.length > 0) return;
        const touch = event.changedTouches[0];
        if (!touch) return;

        const horizontal = touch.clientX - start.x;
        const vertical = touch.clientY - start.y;
        if (
            Math.abs(horizontal) >= 48 &&
            Math.abs(horizontal) > Math.abs(vertical)
        ) {
            if (event.cancelable) event.preventDefault();
            moveWeek(horizontal < 0 ? 1 : -1);
        }
    }

    return (
        <div className="grid min-w-0 gap-2 rounded-lg border bg-card px-2 py-2 sm:px-3">
            <div className="flex min-w-0 flex-wrap items-center justify-between gap-1">
                <Dialog
                    open={pickerOpen}
                    onOpenChange={(open) => {
                        if (open) setJumpDate(date);
                        setPickerOpen(open);
                    }}
                >
                    <DialogTrigger asChild>
                        <Button
                            type="button"
                            variant="ghost"
                            aria-label={
                                monthLabel.format(selectedDate) +
                                ', choose date'
                            }
                            className="min-w-0 justify-start whitespace-normal"
                        >
                            {monthLabel.format(selectedDate)}
                            <ChevronDown aria-hidden="true" />
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Choose date</DialogTitle>
                            <DialogDescription>
                                View the agenda for the selected date.
                            </DialogDescription>
                        </DialogHeader>
                        <form
                            className="grid gap-4"
                            onSubmit={(event) => {
                                event.preventDefault();
                                if (!jumpDate) return;
                                onDateChange(jumpDate);
                                setPickerOpen(false);
                            }}
                        >
                            <div className="grid gap-2">
                                <Label htmlFor="mobile-agenda-date">Date</Label>
                                <Input
                                    id="mobile-agenda-date"
                                    type="date"
                                    required
                                    value={jumpDate}
                                    onChange={(event) =>
                                        setJumpDate(event.target.value)
                                    }
                                />
                            </div>
                            <DialogFooter>
                                <Button type="submit">Go to date</Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
                <div className="flex items-center gap-0.5">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label="Previous week"
                        className="size-8"
                        onClick={() => moveWeek(-1)}
                    >
                        <ChevronLeft aria-hidden="true" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => onDateChange(today)}
                    >
                        Today
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label="Next week"
                        className="size-8"
                        onClick={() => moveWeek(1)}
                    >
                        <ChevronRight aria-hidden="true" />
                    </Button>
                </div>
            </div>
            <ol
                aria-label="Dates in the selected week"
                className="grid touch-pan-y grid-cols-7 gap-0.5 border-t pt-2"
                onTouchStart={handleTouchStart}
                onTouchEnd={handleTouchEnd}
                onTouchCancel={() => {
                    swipeStart.current = null;
                }}
            >
                {Array.from({ length: 7 }, (_, index) => {
                    const day = addDays(monday, index);
                    const value = isoDate(day);
                    const hasContent = daysWithContent.has(value);

                    return (
                        <li key={value} className="min-w-0">
                            <button
                                type="button"
                                aria-label={
                                    fullDate.format(day) +
                                    (hasContent ? ', has content' : '')
                                }
                                aria-current={
                                    value === today ? 'date' : undefined
                                }
                                aria-pressed={value === date}
                                className={cn(
                                    'grid min-h-12 w-full min-w-0 justify-items-center gap-0.5 rounded-md px-0.5 py-1 text-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                    value === date
                                        ? 'bg-primary text-primary-foreground hover:bg-primary-hover'
                                        : 'text-muted-foreground hover:bg-hover-surface hover:text-hover-foreground',
                                    value === today &&
                                        value !== date &&
                                        'bg-primary/10 text-primary',
                                )}
                                onClick={() => onDateChange(value)}
                            >
                                <span>{weekdayLabel.format(day)}</span>
                                <time
                                    dateTime={value}
                                    className="text-sm font-semibold tabular-nums"
                                >
                                    {day.getUTCDate()}
                                </time>
                                <span
                                    aria-hidden="true"
                                    className={cn(
                                        'size-1 rounded-full bg-current',
                                        !hasContent && 'invisible',
                                    )}
                                />
                            </button>
                        </li>
                    );
                })}
            </ol>
        </div>
    );
}
