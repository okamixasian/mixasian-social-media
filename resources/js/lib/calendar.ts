import type { ClientAgenda, Slot } from '@/types/client-content';
export const weekdays = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

export const fullDate = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'full',
    timeZone: 'UTC',
});

export function calendarDate(date: string) {
    return new Date(date + 'T00:00:00Z');
}

export function calendarDates(start: string, end: string) {
    const first = calendarDate(start);
    const last = calendarDate(end);
    first.setUTCDate(first.getUTCDate() - ((first.getUTCDay() + 6) % 7));
    last.setUTCDate(last.getUTCDate() + ((7 - last.getUTCDay()) % 7));

    const days = [];
    for (
        const date = first;
        date <= last;
        date.setUTCDate(date.getUTCDate() + 1)
    ) {
        const key = date.toISOString().slice(0, 10);
        days.push({
            date: key,
            number: date.getUTCDate(),
            inPeriod: key >= start && key <= end,
        });
    }

    return days;
}

export type CalendarDay = {
    date: string;
    number: number;
    inPeriod: boolean;
    slots: Slot[];
};

export function scheduleCalendarDays(agenda: ClientAgenda): CalendarDay[] {
    const byDate = new Map(agenda.days.map(({ date, slots }) => [date, slots]));

    return calendarDates(agenda.start, agenda.end).map((day) => ({
        ...day,
        slots: [...(byDate.get(day.date) ?? [])].sort((a, b) =>
            a.time.localeCompare(b.time),
        ),
    }));
}

export function weekHourRows(days: CalendarDay[]) {
    let first = 24;
    let last = 17;
    const columns = days.map(({ date, slots }) => {
        const byHour = new Map<number, Slot[]>();
        for (const slot of slots) {
            // The server already supplies the local WITA date and HH:mm.
            const hour = Number(slot.time.slice(0, 2));
            first = Math.min(first, hour);
            last = Math.max(last, hour);
            const entries = byHour.get(hour);
            if (entries) entries.push(slot);
            else byHour.set(hour, [slot]);
        }

        return { date, byHour };
    });

    const start = first === 24 ? 8 : Math.max(0, first - 1);
    const end = Math.min(23, Math.max(last, start + 4));

    return Array.from({ length: end - start + 1 }, (_, index) => {
        const hour = start + index;

        return {
            hour,
            cells: columns.map(({ date, byHour }) => ({
                date,
                slots: byHour.get(hour) ?? [],
            })),
        };
    });
}
