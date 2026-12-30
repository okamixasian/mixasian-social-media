import assert from 'node:assert/strict';
import { test } from 'node:test';
import { scheduleCalendarDays } from '../../resources/js/lib/calendar.ts';
import { publicationSummary } from '../../resources/js/lib/content-label.ts';

function day(date, times) {
    return {
        date,
        slots: times.map((time) => ({
            slot: date + ' ' + time,
            time,
            content: { id: date + time, platforms: ['facebook', 'instagram'] },
            available: false,
        })),
    };
}

function week(days) {
    return scheduleCalendarDays({
        start: '2026-12-28',
        end: '2027-01-03',
        days,
    });
}

void test('empty weeks keep seven dates in Monday to Sunday order', () => {
    const dates = week([]);
    assert.equal(dates.length, 7);
    assert.equal(dates[0].date, '2026-12-28');
    assert.equal(dates.at(-1).date, '2027-01-03');
    assert.ok(dates.every(({ slots }) => !slots.length));
});

void test('all weekly cards stay ordered within their own date, including equal times', () => {
    const monday = day('2026-12-28', [
        '10:55',
        '10:05',
        '11:05',
        '10:05',
        '10:00',
        '11:00',
        '10:45',
    ]);
    monday.slots[1].content.id = 33;
    monday.slots[3].content.id = 12;
    monday.slots[4].content.media = ['first', 'second'];
    const days = week([
        monday,
        day('2026-12-29', ['10:30']),
        day('2026-12-30', ['10:01', '10:45']),
    ]);
    assert.deepEqual(
        days.map(({ slots }) => slots.length),
        [7, 1, 2, 0, 0, 0, 0],
    );
    assert.deepEqual(
        days[0].slots.map(({ time }) => time),
        ['10:00', '10:05', '10:05', '10:45', '10:55', '11:00', '11:05'],
    );
    assert.equal(days[0].slots[0].content, monday.slots[4].content);
    assert.equal(days[0].slots[1].content.id, 12);
    assert.equal(days[0].slots[2].content.id, 33);
});

void test('WITA midnight stays on the correct day across the year boundary', () => {
    const days = week([
        day('2026-12-31', ['23:59', '23:45']),
        day('2027-01-01', ['00:15', '00:00']),
    ]);
    assert.deepEqual(
        days[3].slots.map(({ slot }) => slot),
        ['2026-12-31 23:45', '2026-12-31 23:59'],
    );
    assert.deepEqual(
        days[4].slots.map(({ slot }) => slot),
        ['2027-01-01 00:00', '2027-01-01 00:15'],
    );
});

void test('weekly cards distinguish shared status, split results and public summaries', () => {
    const item = {
        platforms: ['facebook', 'instagram'],
        publications: [],
        status: 'scheduled',
    };
    assert.equal(publicationSummary(item).status, 'scheduled');
    item.publications = [
        { platform: 'instagram', status: 'pending' },
        { platform: 'facebook', status: 'pending' },
    ];
    assert.equal(publicationSummary(item).status, 'scheduled');
    item.publications[0].status = 'review';
    item.publications[1].status = 'published';
    assert.deepEqual(publicationSummary(item), {
        status: null,
        targets: [
            { platform: 'facebook', status: 'published' },
            { platform: 'instagram', status: 'needs_review' },
        ],
    });
    item.publications[0].status = 'waiting';
    assert.equal(
        publicationSummary(item).targets[1].status,
        'waiting_for_confirmation',
    );
    item.publications[1].status = 'sending';
    assert.equal(publicationSummary(item).status, 'waiting_for_confirmation');
});

void test('a full month preserves all twenty posts and adjacent dates in calendar order', () => {
    const times = Array.from(
        { length: 20 },
        (_, i) => String(i).padStart(2, '0') + ':00',
    );
    const days = scheduleCalendarDays({
        start: '2026-12-01',
        end: '2026-12-31',
        days: [
            day('2026-12-16', [...times].reverse()),
            day('2027-01-01', ['00:00']),
        ],
    });
    assert.equal(days.length % 7, 0);
    assert.deepEqual(
        days.find((d) => d.date === '2026-12-16').slots.map((s) => s.time),
        times,
    );
    const next = days.find((d) => d.date === '2027-01-01');
    assert.equal(next.inPeriod, false);
    assert.equal(next.slots.length, 1);
});
