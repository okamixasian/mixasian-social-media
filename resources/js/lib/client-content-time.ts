const witaDate = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: 'Asia/Makassar',
});

const witaTime = new Intl.DateTimeFormat('id-ID', {
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
    timeZone: 'Asia/Makassar',
});

export function formatWitaDateTime(value: string) {
    const date = new Date(value);

    return witaDate.format(date) + ', ' + witaTime.format(date) + ' WITA';
}
