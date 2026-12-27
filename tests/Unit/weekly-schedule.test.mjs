import assert from 'node:assert/strict';
import { test } from 'node:test';
import { addWeeklyTime } from '../../resources/js/lib/weekly-schedule.ts';

function week() {
    return Array.from({ length: 7 }, (_, index) => ({
        enabled: index === 0,
        times: index === 0 ? ['08:00', '12:00', '17:00'] : ['17:00', '08:00'],
    }));
}

void test('adds a sorted time once even on disabled days and preserves switches', () => {
    const days = week();
    const result = addWeeklyTime(days, '12:00', false);
    assert.deepEqual(result.fullDays, []);
    for (const [index, day] of result.days.entries()) {
        assert.deepEqual(day.times, ['08:00', '12:00', '17:00']);
        assert.equal(day.enabled, days[index].enabled);
    }
    assert.deepEqual(days[1].times, ['17:00', '08:00']);
});

void test('blocks all edits when any day would exceed 22, but allows existing times and enabling all days', () => {
    const days = week();
    const full = Array.from(
        { length: 22 },
        (_, i) => String(i).padStart(2, '0') + ':00',
    );
    days[2].times = full;
    days[6].times = full;
    const original = structuredClone(days);
    const blocked = addWeeklyTime(days, '22:00', true);
    assert.deepEqual(blocked.fullDays, [2, 6]);
    assert.deepEqual(blocked.days, original);
    const allowed = addWeeklyTime(days, '21:00', true);
    assert.deepEqual(allowed.fullDays, []);
    assert.ok(
        allowed.days.every((day) => day.enabled && day.times.includes('21:00')),
    );
    assert.equal(allowed.days[2].times.length, 22);
});
