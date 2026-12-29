const timeZone = 'Asia/Makassar';

const weekday = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    timeZone,
});

const dayAndMonth = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    timeZone,
});

const witaTime = new Intl.DateTimeFormat('id-ID', {
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
    timeZone,
});

export function formatWitaDay(date: Date) {
    return weekday.format(date) + ', ' + dayAndMonth.format(date);
}

export function formatWitaDateTime(value: string) {
    const date = new Date(value);

    return (
        formatWitaDay(date) +
        ' · ' +
        witaTime.format(date).replace('.', ':') +
        ' WITA'
    );
}

export function formatWitaSlot(slot: string) {
    return formatWitaDateTime(slot.replace(' ', 'T') + ':00+08:00');
}

const dateParts = new Intl.DateTimeFormat('id-ID', {
    timeZone,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
});

export function witaDate(date = new Date()) {
    const parts = Object.fromEntries(
        dateParts.formatToParts(date).map(({ type, value }) => [type, value]),
    );
    return [parts.year, parts.month, parts.day].join('-');
}

export function witaSlot(iso?: string | null) {
    if (!iso) return null;
    const date = new Date(iso);
    return witaDate(date) + ' ' + witaTime.format(date).replace('.', ':');
}
