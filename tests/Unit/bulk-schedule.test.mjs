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
const booked = 'This time slot is already booked. Choose another one.';
const conflict = { kind: 'conflict', message: booked };

const range = initialBatchRange(defaults.date);
const available = availableSlots(range, '10:00', new Set(), now);

function draft(id, file) {
    return newRow(id, defaults.platforms, file);
}

void test('inclusive WITA range skips past and occupied minutes, includes weekends and reports overflow', () => {
    const dates = { start: '2026-12-18', end: '2026-12-22' };
    const times = availableSlots(
        dates,
        '10:37',
        new Set(['2026-12-21 10:37']),
        '2026-12-18 10:37',
    );
    assert.deepEqual(times, [
        '2026-12-19 10:37',
        '2026-12-20 10:37',
        '2026-12-22 10:37',
    ]);
    const rows = assignSlots(
        Array.from({ length: 4 }, (_, i) => draft(i, photo)),
        times,
    );
    assert.deepEqual(
        batchPayload(rows).items.map((item) => item.slot),
        [...times, null],
    );
    assert.match(
        issues(rows[3], rows, new Set(), now)[0].message,
        /Perpanjang rentang/,
    );
    const expanded = availableSlots(
        { start: dates.start, end: '2026-12-31' },
        '10:37',
        new Set(),
        now,
    );
    assert.equal(expanded.length, 14);
    assert.equal(
        assignSlots(rows, expanded)[3].content.slot,
        '2026-12-21 10:37',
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
        availableSlots({ start, end: '2027-01-29' }, '10:00', new Set(), now)
            .length,
        30,
    );
    assert.deepEqual(
        availableSlots({ start, end: '2027-01-30' }, '10:00', new Set(), now),
        [],
    );
    assert.equal(
        availableSlots({ start, end: start }, '10:00', new Set(), now).length,
        1,
    );
});

void test('empty, invalid and fully booked times leave automatic rows unassigned', () => {
    const dates = { start: defaults.date, end: defaults.date };
    for (const time of ['', '24:00', '09:60', '07:59', '08:00', '14:30']) {
        const times = availableSlots(
            dates,
            time,
            new Set([defaults.date + ' 14:30']),
            now,
        );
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
        new Set(),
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

void test('a new upload skips booked or expired times without hiding a stale booking on a previous item', () => {
    const rows = assignSlots([draft(1, photo)], available);
    const occupied = new Set(['2026-12-16 10:00', '2026-12-17 10:00']);
    const fresh = availableSlots(range, '10:00', occupied, '2026-12-16 10:01');
    const [added] = assignSlots([draft(2, video)], fresh, rows);
    assert.equal(added.content.slot, '2026-12-18 10:00');
    assert.equal(rows[0].content.slot, '2026-12-16 10:00');
    assert.equal(
        primaryIssue(issues(rows[0], [...rows, added], occupied, now)).kind,
        'conflict',
    );
});

void test('discarding a new item leaves the batch ready and its next slot available', () => {
    const rows = assignSlots([draft(1, photo)], available);
    const [pending] = assignSlots([draft(2)], available, rows);
    pending.content.media = [video];
    assert.equal(pending.content.slot, '2026-12-17 10:00');
    assert.equal(rows.length, 1);
    assert.deepEqual(issues(rows[0], rows, new Set(), now), []);
    assert.deepEqual(batchPayload(rows).uploads, [photo]);
    assert.equal(
        assignSlots([draft(3)], available, rows)[0].content.slot,
        pending.content.slot,
    );
});

void test('Apply changes commits once, validates the item and retains custom accounts', () => {
    const rows = assignSlots([draft(1, photo)], available);
    const [pending] = assignSlots([draft(2)], available, rows);
    const applied = applyRowChanges(rows, pending, pending.content);
    assert.equal(applied.length, 2);
    assert.equal(applied[0], rows[0]);
    assert.deepEqual(applied[1].content.platforms, ['instagram', 'facebook']);
    assert.deepEqual(issues(applied[1], applied, new Set(), now), [
        { kind: 'content', message: 'Masukkan judul.' },
        { kind: 'content', message: 'Tambahkan media.' },
    ]);
    const corrected = applyRowChanges(applied, applied[1], {
        ...applied[1].content,
        title: 'Second item',
        media: [photo],
        platforms: ['facebook'],
    });
    assert.equal(corrected.length, 2);
    assert.equal(corrected[0], rows[0]);
    assert.equal(applied[1].content.title, '');
    assert.equal(corrected[1].content.title, 'Second item');
    assert.deepEqual(corrected[1].content.platforms, ['facebook']);
    assert.equal(corrected[1].manualPlatforms, true);
    assert.equal(corrected[1].content.slot, '2026-12-17 10:00');
    assert.deepEqual(issues(corrected[1], corrected, new Set(), now), []);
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
        availableSlots(
            initialBatchRange('2026-12-19'),
            '10:00',
            new Set(),
            now,
        ),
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

void test('checks past, occupied and duplicated slots on both rows', () => {
    const [a] = assignSlots([draft(1, photo)], available);
    const [b] = assignSlots([draft(2, video)], available);
    for (const row of [a, b])
        assert.deepEqual(
            primaryIssue(issues(row, [a, b], new Set(), now)),
            conflict,
        );
    assert.deepEqual(
        primaryIssue(issues(a, [a], new Set([a.content.slot]), now)),
        conflict,
    );
    assert.match(
        issues(a, [a], new Set(), a.content.slot)[0].message,
        /akan datang/,
    );
    const [c] = applyRowChanges([b], b, {
        ...b.content,
        slot: '2026-12-16 12:15',
    });
    assert.deepEqual(issues(c, [a, c], new Set(), now), []);
});

void test('only schedule errors belong to the time picker even when the wording overlaps', () => {
    const [row] = assignSlots([draft(1, photo)], available);
    for (const slot of [null, '2026-12-16 07:00', '2026-12-16 08:00']) {
        row.content.slot = slot;
        const local = issues(row, [row], new Set(), now);
        assert.equal(primaryIssue(local).kind, 'schedule');
    }

    const message = 'Unavailable';
    assert.deepEqual(primaryIssue([], { slot: message }), {
        kind: 'schedule',
        message,
    });
    for (const field of ['title', 'media.0', 'platforms.0']) {
        assert.deepEqual(primaryIssue([], { [field]: message }), {
            kind: 'content',
            message,
        });
    }
});

void test('review prioritizes a booking conflict without dropping other local or server errors', () => {
    const rows = assignSlots([draft(1, photo)], available);
    const [row] = rows;
    row.content.media = [];
    const taken = new Set([row.content.slot]);
    const local = issues(row, rows, taken, now);
    assert.deepEqual(local, [
        conflict,
        { kind: 'content', message: 'Tambahkan media.' },
    ]);
    assert.deepEqual(primaryIssue(local, { slot: booked }), conflict);

    const server = { 1: { title: 'Check the title.', slot: booked } };
    assert.deepEqual(
        primaryIssue(issues(row, rows, new Set(), now), server[1]),
        conflict,
    );
    const moved = applyRowChanges(rows, row, {
        ...row.content,
        slot: '2026-12-16 12:15',
    });
    const retained = remainingErrors(server, rows, moved);
    assert.deepEqual(retained, { 1: { title: 'Check the title.' } });
    assert.deepEqual(
        primaryIssue(issues(moved[0], moved, taken, now), retained[1]),
        { kind: 'content', message: 'Tambahkan media.' },
    );
    assert.deepEqual(primaryIssue([], retained[1]), {
        kind: 'content',
        message: 'Check the title.',
    });
    assert.equal(primaryIssue([]), undefined);
});

void test('maps server indices to submitted row IDs and preserves nested fields', () => {
    const submitted = [draft(12, photo), draft(3, video), draft(7, photo)];
    const result = mapBatchErrors(submitted, {
        'items.2.slot': booked,
        'items.0.media.1': 'Invalid photo.',
        'items.1.rendered_music_video': 'Invalid video.',
    });

    assert.deepEqual(result, {
        byId: {
            12: { 'media.1': 'Invalid photo.' },
            3: { rendered_music_video: 'Invalid video.' },
            7: { slot: booked },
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
        1: { title: 'Missing' },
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
    const validate = (row) => issues(row, [row], new Set(), now);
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
