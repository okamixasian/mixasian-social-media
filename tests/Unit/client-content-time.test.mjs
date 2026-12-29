import assert from 'node:assert/strict';
import { test } from 'node:test';
import { calendarDate } from '../../resources/js/lib/calendar.ts';
import {
    formatWitaDateTime,
    formatWitaDay,
    formatWitaSlot,
    witaDate,
    witaSlot,
} from '../../resources/js/lib/client-content-time.ts';

void test('calendar labels and slot summaries agree with the WITA publication time', () => {
    const date = calendarDate('2026-12-17');
    const label = 'Kamis, 17 Desember · 10:00 WITA';
    assert.equal(formatWitaDay(date), 'Kamis, 17 Desember');
    assert.equal(formatWitaSlot('2026-12-17 10:00'), label);
    assert.equal(formatWitaDateTime('2026-12-17T02:00:00Z'), label);
});

void test('the 24-hour clock rolls over at midnight in Makassar', () => {
    assert.equal(
        formatWitaDateTime('2026-12-31T15:59:00Z'),
        'Kamis, 31 Desember · 23:59 WITA',
    );
    assert.equal(
        formatWitaDateTime('2026-12-31T16:00:00Z'),
        'Jumat, 1 Januari · 00:00 WITA',
    );
});

void test('the editor initializes the WITA date and restores the exact saved minute', () => {
    assert.equal(witaDate(new Date('2026-12-31T16:00:00Z')), '2027-01-01');
    assert.equal(witaSlot('2026-12-31T16:07:00Z'), '2027-01-01 00:07');
    assert.equal(witaSlot('2027-01-01T09:43:00+08:00'), '2027-01-01 09:43');
    assert.equal(witaSlot(null), null);
});
