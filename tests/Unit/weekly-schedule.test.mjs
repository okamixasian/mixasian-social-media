import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    scheduleCalendarDays,
    weekHourRows,
} from '../../resources/js/lib/calendar.ts';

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
    return weekHourRows(
        scheduleCalendarDays({ start: '2026-12-28', end: '2027-01-03', days }),
    );
}

void test('empty weeks keep seven aligned cells and the default hour range', () => {
    const rows = week([]);
    assert.equal(rows[0].hour, 8);
    assert.equal(rows.at(-1).hour, 17);
    for (const row of rows) {
        assert.equal(row.cells.length, 7);
        assert.ok(row.cells.every(({ slots }) => !slots.length));
    }
});

void test('nearby posts share an hour row without collapsing times or duplicating platforms', () => {
    const monday = day('2026-12-28', [
        '10:55',
        '10:05',
        '11:05',
        '10:10',
        '10:00',
        '11:00',
        '10:45',
    ]);
    const rows = week([
        monday,
        day('2026-12-29', ['10:30']),
        day('2026-12-30', ['10:01', '10:45']),
    ]);
    const ten = rows.find(({ hour }) => hour === 10);
    const eleven = rows.find(({ hour }) => hour === 11);
    assert.deepEqual(
        ten.cells.map(({ slots }) => slots.length),
        [5, 1, 2, 0, 0, 0, 0],
    );
    assert.deepEqual(
        ten.cells[0].slots.map(({ time }) => time),
        ['10:00', '10:05', '10:10', '10:45', '10:55'],
    );
    assert.deepEqual(
        eleven.cells[0].slots.map(({ time }) => time),
        ['11:00', '11:05'],
    );
    assert.equal(ten.cells[0].slots[0].content, monday.slots[4].content);
    assert.equal(
        rows.flatMap((row) => row.cells.flatMap((cell) => cell.slots)).length,
        10,
    );
});

void test('WITA midnight stays on the correct day across the year boundary', () => {
    const rows = week([
        day('2026-12-31', ['23:59', '23:45']),
        day('2027-01-01', ['00:15', '00:00']),
    ]);
    assert.equal(rows.length, 24);
    assert.deepEqual(
        rows[0].cells[4].slots.map(({ slot }) => slot),
        ['2027-01-01 00:00', '2027-01-01 00:15'],
    );
    assert.deepEqual(
        rows[23].cells[3].slots.map(({ slot }) => slot),
        ['2026-12-31 23:45', '2026-12-31 23:59'],
    );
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
