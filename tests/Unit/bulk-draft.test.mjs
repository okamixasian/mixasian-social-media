import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    initialBatchRange,
    newRow,
    batchPayload,
    draftMetadata,
    draftSnapshot,
    draftChanged,
    batchTransfer,
    restoreDraft,
    uploadProblem,
} from '../../resources/js/lib/bulk-schedule.ts';

const defaults = {
    date: '2026-12-16',
    platforms: ['instagram', 'facebook'],
};
const photo = new File(['jpg'], 'photo.jpg', { type: 'image/jpeg' });
const video = new File(['mp4'], 'sample.mp4', { type: 'video/mp4' });
const range = initialBatchRange(defaults.date);

function draft(id, file) {
    return newRow(id, defaults.platforms, file);
}

void test('draft restore keeps incomplete rows, file order, shared media and manual overrides', () => {
    const second = new File(['other'], 'photo.jpg', { type: 'image/jpeg' });
    const settings = { range, time: '10:00', platforms: defaults.platforms };
    const rows = [draft(1, photo), draft(2), draft(3, photo)];
    rows[0].content.media.push(second);
    rows[0].content.slot = '2026-12-19 11:30';
    rows[0].content.platforms = ['facebook'];
    rows[0].manualSlot = rows[0].manualPlatforms = true;
    rows[1].content.caption = 'unfinished\ncaption';
    const initial = batchPayload(rows);
    const metadata = draftMetadata(rows, initial, settings, 'feed');
    const saved = {
        ...metadata,
        version: 'v1',
        files: [{ id: 'a' }, { id: 'b' }],
    };
    const snapshot = draftSnapshot(saved, initial.uploads, metadata);
    const { rows: restored } = restoreDraft(
        { ...saved, uploadFormat: 'feed' },
        initial.uploads,
    );
    const payload = batchPayload(restored);
    assert.deepEqual(payload.uploads, [photo, second]);
    assert.equal(restored[2].content.media[0], restored[0].content.media[0]);
    const current = draftMetadata(restored, payload, settings, 'feed');
    assert.equal(draftChanged(snapshot, current, payload.uploads), false);
    assert.deepEqual(batchTransfer(payload, snapshot, current).uploads, []);
    restored[0].content.media.reverse();
    const reversed = batchPayload(restored);
    assert.equal(draftChanged(snapshot, current, reversed.uploads), true);
    const reordered = batchTransfer(reversed, snapshot);
    assert.deepEqual(JSON.parse(reordered.batch).references, ['b', 'a']);
    assert.deepEqual(reordered.uploads, []);
    const replacement = new File(['jpg'], 'photo.jpg', { type: 'image/jpeg' });
    restored[0].content.media[0] = replacement;
    const modified = batchPayload(restored);
    const transfer = batchTransfer(
        modified,
        snapshot,
        draftMetadata(restored, modified, settings, 'feed'),
    );
    assert.equal(transfer.uploads.length, 1);
    assert.equal(transfer.uploads[0], replacement);
    assert.deepEqual(JSON.parse(transfer.batch).references, ['new', 'a']);
    assert.equal(
        draftChanged(
            snapshot,
            { ...current, upload_format: 'story' },
            payload.uploads,
        ),
        true,
    );
});

void test('scheduled draft sends only new cover and direct batches keep the original payload', () => {
    const row = draft(1, video);
    row.content.cover = photo;
    row.content.music = new File(['audio'], 'music.mp3', {
        type: 'audio/mpeg',
    });
    const payload = batchPayload([row]);
    const metadata = draftMetadata(
        [row],
        payload,
        { range, time: '', platforms: [] },
        'reels',
    );
    const fresh = draftSnapshot(null, [], metadata);
    assert.equal(batchTransfer(payload, fresh), payload);
    assert.equal(batchTransfer(payload, fresh, metadata).uploads.length, 3);
    const snapshot = draftSnapshot(
        { version: 'v2', files: [{ id: 'v' }, { id: 'c' }, { id: 'm' }] },
        payload.uploads,
        metadata,
    );
    const prepared = new File(['new'], 'cover.jpg', { type: 'image/jpeg' });
    row.content.cover = prepared;
    const transfer = batchTransfer(batchPayload([row]), snapshot);
    const batch = JSON.parse(transfer.batch);
    assert.deepEqual(batch.references, ['v', 'new', 'm']);
    assert.equal(batch.draft_version, 'v2');
    assert.equal(batch.items[0].cover, 1);
    assert.equal('manualSlot' in batch.items[0], false);
    assert.deepEqual(transfer.uploads, [prepared]);
    const large = new File([new Uint8Array(300000)], 'large.mp4');
    const limits = {
        items: 10,
        files: 10,
        bodyBytes: 400000,
        fileBytes: 500000,
    };
    const full = batchPayload([draft(1, large)]);
    assert.match(uploadProblem(full, limits), /terlalu besar/);
    assert.ok(!uploadProblem(full, limits, new Map([[large, 'saved']])));
});

void test('missing media can be replaced without changing references for other files', () => {
    const row = draft(1, photo);
    const second = new File(['keep'], 'keep.jpg', { type: 'image/jpeg' });
    row.content.media.push(second);
    const data = draftMetadata(
        [row],
        batchPayload([row]),
        { range, time: '', platforms: [] },
        'feed',
    );
    const saved = {
        ...data,
        uploadFormat: 'feed',
        version: 'version',
        files: [{ id: 'lost' }, { id: 'keep' }],
    };
    const { rows, errors, snapshot } = restoreDraft(saved, [null, second]);
    assert.match(errors[1].media, /tidak tersedia/);
    assert.deepEqual(rows[0].content.media, [second]);
    rows[0].content.media.unshift(photo);
    const transfer = batchTransfer(batchPayload(rows), snapshot);
    assert.deepEqual(JSON.parse(transfer.batch).references, ['new', 'keep']);
    assert.deepEqual(transfer.uploads, [photo]);
});
