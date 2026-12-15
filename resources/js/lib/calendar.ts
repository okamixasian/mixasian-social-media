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
