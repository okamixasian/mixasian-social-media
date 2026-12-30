import {
    remainingErrors,
    mapBatchErrors,
} from '../../resources/js/lib/bulk-schedule-errors.ts';
import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    applyRowChanges,
    assignSlots,
    availableSlots,
    initialBatchRange,
    batchRangeError,
    reviewContentCount,
    newRow,
    batchPayload,
    issues,
    primaryIssue,
    uploadProblem,
    mb,
} from '../../resources/js/lib/bulk-schedule.ts';

const defaults = {
    date: '2026-12-16',
    platforms: ['instagram', 'facebook'],
};
const photo = new File(['jpg'], 'photo.jpg', { type: 'image/jpeg' });
const video = new File(['mp4'], 'sample.mp4', { type: 'video/mp4' });
const now = '2026-12-16 08:00';

const range = initialBatchRange(defaults.date);
const available = availableSlots(range, '10:00', now);

function draft(id, file) {
    return newRow(id, defaults.platforms, file);
}

void test('review count tracks rows and inclusive calendar days independently of available slots', () => {
    const july = { start: '2026-07-01', end: '2026-07-10' };
    const rows = [];
    assert.equal(reviewContentCount(rows, july), '0 / 10');

    rows.push(draft(1, photo));
    assert.equal(reviewContentCount(rows, july), '1 / 10');

    rows.push(...Array.from({ length: 11 }, (_, i) => draft(i + 2, photo)));
    assert.equal(reviewContentCount(rows, july), '12 / 10');

    assert.equal(
        reviewContentCount(rows.slice(0, 1), {
            start: '2026-07-01',
            end: '2026-07-01',
        }),
        '1 / 1',
    );
});

void test('review count hides the day total for incomplete or invalid ranges', () => {
    const rows = [draft(1)];
    const start = '2026-07-01';
    for (const end of ['', '2026-06-30', '2026-07-31', 'invalid']) {
        assert.equal(reviewContentCount(rows, { start, end }), '1');
    }
    assert.equal(
        reviewContentCount(rows, { start: '2026-02-30', end: '2026-03-01' }),
        '1',
    );
});

void test('inclusive WITA range skips past minutes, includes weekends and reports overflow', () => {
    const dates = { start: '2026-12-18', end: '2026-12-22' };
    const times = availableSlots(dates, '10:37', '2026-12-18 10:37');
    assert.deepEqual(times, [
        '2026-12-19 10:37',
        '2026-12-20 10:37',
        '2026-12-21 10:37',
        '2026-12-22 10:37',
    ]);
    const rows = assignSlots(
        Array.from({ length: 5 }, (_, i) => draft(i, photo)),
        times,
    );
    assert.deepEqual(
        batchPayload(rows).items.map((item) => item.slot),
        [...times, null],
    );
    assert.match(issues(rows[4], now)[0].message, /Perpanjang rentang/);
    const expanded = availableSlots(
        { start: dates.start, end: '2026-12-31' },
        '10:37',
        now,
    );
    assert.equal(expanded.length, 14);
    assert.equal(
        assignSlots(rows, expanded)[4].content.slot,
        '2026-12-22 10:37',
    );
});

void test('one day, reversed dates, and the inclusive 30-day limit work across a year boundary', () => {
    const start = '2026-12-31';
    assert.deepEqual(initialBatchRange(start), { start, end: '2027-01-06' });
    assert.match(
        batchRangeError({ start, end: '2026-12-30' }),
        /sama atau setelah/,
    );
    assert.match(batchRangeError({ start, end: '2027-01-30' }), /30 hari/);
    assert.equal(batchRangeError({ start, end: '2027-01-29' }), undefined);
    assert.equal(
        availableSlots({ start, end: '2027-01-29' }, '10:00', now).length,
        30,
    );
    assert.deepEqual(
        availableSlots({ start, end: '2027-01-30' }, '10:00', now),
        [],
    );
    assert.equal(availableSlots({ start, end: start }, '10:00', now).length, 1);
});

void test('empty, invalid and past times leave automatic rows unassigned', () => {
    const dates = { start: defaults.date, end: defaults.date };
    for (const time of ['', '24:00', '09:60', '07:59', '08:00']) {
        const times = availableSlots(dates, time, now);
        assert.deepEqual(times, []);
        assert.equal(
            assignSlots([draft(1, photo)], times)[0].content.slot,
            null,
        );
    }
});

void test('range and hour changes retain manual times, uploads, captions and accounts', () => {
    const rows = assignSlots(
        [draft(1, photo), draft(2, video), draft(3, photo)],
        available,
    );
    const manual = applyRowChanges(rows, rows[0], {
        ...rows[0].content,
        slot: '2026-12-18 12:15',
        caption: 'Keep this',
        platforms: ['instagram'],
    });
    const slots = availableSlots(
        { start: '2026-12-17', end: '2026-12-19' },
        '12:15',
        now,
    );
    const changed = assignSlots(manual, slots);
    assert.equal(changed[0], manual[0]);
    assert.equal(changed[1].content.media[0], video);
    assert.deepEqual(
        batchPayload(changed).items.map((item) => item.slot),
        ['2026-12-18 12:15', '2026-12-17 12:15', '2026-12-19 12:15'],
    );
    const reset = assignSlots(changed, available);
    assert.equal(reset[0], manual[0]);
    assert.deepEqual(
        reset.map((row) => row.content.slot),
        ['2026-12-18 12:15', '2026-12-16 10:00', '2026-12-17 10:00'],
    );
});

void test('discarding a new item leaves the batch ready and its next slot available', () => {
    const rows = assignSlots([draft(1, photo)], available);
    const [pending] = assignSlots([draft(2)], available, rows);
    pending.content.media = [video];
    assert.equal(pending.content.slot, '2026-12-17 10:00');
    assert.equal(rows.length, 1);
    assert.deepEqual(issues(rows[0], now), []);
    assert.deepEqual(batchPayload(rows).uploads, [photo]);
    assert.equal(
        assignSlots([draft(3)], available, rows)[0].content.slot,
        pending.content.slot,
    );
});

void test('Apply changes commits once, validates the item without title and retains custom accounts', () => {
    const rows = assignSlots([draft(1, photo)], available);
    const [pending] = assignSlots([draft(2)], available, rows);
    const applied = applyRowChanges(rows, pending, pending.content);
    assert.equal(applied.length, 2);
    assert.equal(applied[0], rows[0]);
    assert.equal('title' in applied[1].content, false);
    assert.deepEqual(applied[1].content.platforms, ['instagram', 'facebook']);
    assert.deepEqual(issues(applied[1], now), [
        { kind: 'content', message: 'Tambahkan media.' },
    ]);
    const corrected = applyRowChanges(applied, applied[1], {
        ...applied[1].content,
        caption: 'Second item',
        media: [photo],
        platforms: ['facebook'],
    });
    assert.equal(corrected.length, 2);
    assert.equal(corrected[0], rows[0]);
    assert.equal(applied[1].content.caption, '');
    assert.equal(corrected[1].content.caption, 'Second item');
    assert.deepEqual(corrected[1].content.platforms, ['facebook']);
    assert.equal(corrected[1].manualPlatforms, true);
    assert.equal(corrected[1].content.slot, '2026-12-17 10:00');
    assert.deepEqual(issues(corrected[1], now), []);
});

void test('manual times outside the new range remain in the submitted item', () => {
    const [row] = assignSlots([draft(1, photo)], available);
    const manual = applyRowChanges([row], row, {
        ...row.content,
        slot: '2026-12-24 23:59',
    });
    const rows = assignSlots([...manual, draft(2, video)], available);
    assert.deepEqual(
        batchPayload(rows).items.map((item) => item.slot),
        ['2026-12-24 23:59', '2026-12-16 10:00'],
    );
});

void test('manual slots survive date changes and adding or deleting rows never reflows existing items', () => {
    const rows = assignSlots(
        [draft(1, photo), draft(2, photo), draft(3, video)],
        available,
    );
    const edited = applyRowChanges(rows, rows[0], {
        ...rows[0].content,
        slot: '2026-12-19 10:00',
    });
    const remaining = [edited[0], edited[2]];
    const [extra] = assignSlots([draft(4, photo)], available, remaining);
    assert.deepEqual(
        [...remaining, extra].map((row) => row.content.slot),
        ['2026-12-19 10:00', '2026-12-18 10:00', '2026-12-20 10:00'],
    );
    const changed = assignSlots(
        [...remaining, extra],
        availableSlots(initialBatchRange('2026-12-19'), '10:00', now),
    );
    assert.deepEqual(
        changed.map((row) => row.content.slot),
        ['2026-12-19 10:00', '2026-12-20 10:00', '2026-12-21 10:00'],
    );
});

void test('retains file identity when reusing a Story and replacing just one copy', () => {
    const [row] = assignSlots([draft(1, video)], available);
    row.content.format = 'story';
    const [copy] = assignSlots(
        [{ ...row, id: 2, manualSlot: false }],
        available,
        [row],
    );
    assert.equal(copy.content.slot, '2026-12-17 10:00');
    const payload = () => batchPayload([row, copy]);
    assert.equal(payload().uploads.length, 1);
    assert.equal(
        uploadProblem(payload(), {
            items: 52,
            files: 1,
            fileBytes: 50 * mb,
            bodyBytes: 55 * mb,
        }),
        '',
    );
    copy.content = { ...row.content, media: [photo] };
    assert.deepEqual(
        payload().items.map((item) => item.media),
        [[0], [1]],
    );
    assert.equal(payload().uploads[0], video);
    assert.equal(payload().uploads[1], photo);
    assert.ok(
        uploadProblem(payload(), {
            items: 52,
            files: 1,
            fileBytes: 50 * mb,
            bodyBytes: 55 * mb,
        }),
    );
    assert.ok(
        uploadProblem(payload(), {
            items: 52,
            files: 20,
            fileBytes: 50 * mb,
            bodyBytes: 1024,
        }),
    );
});

void test('shared publish times are allowed while past times are rejected', () => {
    const [a] = assignSlots([draft(1, photo)], available);
    const [b] = assignSlots([draft(2, video)], available);
    assert.deepEqual(issues(a, now), []);
    assert.deepEqual(issues(b, now), []);
    assert.match(issues(a, a.content.slot)[0].message, /akan datang/);
});

void test('only schedule errors belong to the time picker even when the wording overlaps', () => {
    const [row] = assignSlots([draft(1, photo)], available);
    for (const slot of [null, '2026-12-16 07:00', '2026-12-16 08:00']) {
        row.content.slot = slot;
        const local = issues(row, now);
        assert.equal(primaryIssue(local).kind, 'schedule');
    }

    const message = 'Unavailable';
    assert.deepEqual(primaryIssue([], { slot: message }), {
        kind: 'schedule',
        message,
    });
    for (const field of ['caption', 'media.0', 'platforms.0']) {
        assert.deepEqual(primaryIssue([], { [field]: message }), {
            kind: 'content',
            message,
        });
    }
});

void test('maps server indices to submitted row IDs and preserves nested fields', () => {
    const submitted = [draft(12, photo), draft(3, video), draft(7, photo)];
    const result = mapBatchErrors(submitted, {
        'items.2.slot': 'Invalid slot.',
        'items.0.media.1': 'Invalid photo.',
        'items.1.rendered_music_video': 'Invalid video.',
    });

    assert.deepEqual(result, {
        byId: {
            12: { 'media.1': 'Invalid photo.' },
            3: { rendered_music_video: 'Invalid video.' },
            7: { slot: 'Invalid slot.' },
        },
        message:
            'Tidak ada konten yang dijadwalkan. Periksa baris yang ditandai.',
    });
});

void test('keeps publication errors on each item and combines unique global messages in order', () => {
    const result = mapBatchErrors([draft(8, video), draft(4, photo)], {
        destination: 'Check the account.',
        'items.1.publication': 'Reconnect Meta.',
        'items.0.publication': 'Reconnect Meta.',
        'items.2.slot': 'Missing item.',
        'uploads.0': 'Invalid upload.',
    });

    assert.deepEqual(result, {
        byId: {
            4: { publication: 'Reconnect Meta.' },
            8: { publication: 'Reconnect Meta.' },
        },
        message:
            'Check the account. Reconnect Meta. Missing item. Invalid upload.',
    });
});

void test('keeps validation on the right file after deleting a row and changing a slot', () => {
    const previous = assignSlots(
        [draft(1, photo), draft(2, photo), draft(3, video)],
        available,
    );
    const errors = {
        1: { caption: 'Missing' },
        2: { 'media.0': 'Invalid image', slot: 'Unavailable' },
    };
    const next = applyRowChanges(previous.slice(1), previous[1], {
        ...previous[1].content,
        slot: '2026-12-17 12:15',
    });
    const retained = remainingErrors(errors, previous, next);
    assert.deepEqual(retained, { 2: { 'media.0': 'Invalid image' } });
    const replacement = new File(['better'], 'photo.jpg', {
        type: 'image/jpeg',
    });
    const [corrected] = applyRowChanges(next, next[0], {
        ...next[0].content,
        media: [replacement],
    });
    assert.deepEqual(remainingErrors(retained, next, [corrected]), {});
});

void test('checks the published media, including Story music and Instagram Reel covers', () => {
    const image = new File(['png'], 'image.png', { type: 'image/png' });
    const music = new File(['audio'], 'song.mp3', { type: 'audio/mpeg' });
    const [story] = assignSlots([draft(1, image)], available);
    story.content.format = 'story';
    const validate = (row) => issues(row, now);
    assert.match(validate(story)[0].message, /JPEG/);
    story.content.music = music;
    assert.deepEqual(validate(story), []);
    const [reel] = assignSlots([draft(2, video)], available);
    reel.content.cover = image;
    reel.content.music = music;
    assert.match(validate(reel)[0].message, /JPEG/);
    reel.content.platforms = ['facebook'];
    assert.deepEqual(validate(reel), []);
});
