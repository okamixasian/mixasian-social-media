import assert from 'node:assert/strict';
import { resolveObjectURL } from 'node:buffer';
import { contentLabel } from '../../resources/js/lib/content-label.ts';
import { test } from 'node:test';
import { batchPayload, newRow } from '../../resources/js/lib/bulk-schedule.ts';
import {
    draftActionLabel,
    initialDraft,
    patchDraft,
    reorderFiles,
    syncDraftPreviews,
} from '../../resources/js/lib/content-editor.ts';

void test('content labels for cards, delete confirmation and history use a caption excerpt or the format', () => {
    for (const [format, label] of Object.entries({
        feed: 'Feed',
        reels: 'Reel',
        story: 'Story',
    })) {
        for (const caption of [null, '', '  \n ']) {
            assert.equal(contentLabel({ format, caption }), label);
        }
    }
    const item = initialDraft(null);
    item.caption = '  Launch\n\n  ' + '🎥'.repeat(120);
    assert.equal(contentLabel(item), 'Launch ' + '🎥'.repeat(72) + '…');
    assert.equal(item.caption, '  Launch\n\n  ' + '🎥'.repeat(120));
});

void test('toolbar drafts start unscheduled and calendar slots can be changed or cleared', () => {
    const empty = initialDraft(null);
    assert.equal(empty.slot, null);
    assert.equal(draftActionLabel(empty.slot), 'Save as Draft');

    const calendar = initialDraft('2026-12-17 10:00');
    assert.equal(calendar.slot, '2026-12-17 10:00');
    assert.equal(draftActionLabel(calendar.slot), 'Schedule publish');

    const changed = patchDraft({ slot: '2026-12-18 12:15' })(calendar);
    assert.equal(changed.slot, '2026-12-18 12:15');
    assert.equal(draftActionLabel(changed.slot), 'Schedule publish');
    const cleared = patchDraft({ slot: null })(changed);
    assert.equal(cleared.slot, null);
    assert.equal(draftActionLabel(cleared.slot), 'Save as Draft');
});

void test('drafts allow scheduling and scheduled edits keep Save changes', () => {
    const item = {
        format: 'reels',
        platforms: ['instagram'],
        caption: 'Original caption',
    };
    for (const slot of [null, '2026-12-17 10:00']) {
        const editor = initialDraft(slot, item);
        assert.equal(editor.slot, slot);
        assert.equal('title' in editor, false);
        assert.deepEqual(editor.platforms, ['instagram']);
        assert.equal(editor.caption, item.caption);
        assert.equal(
            draftActionLabel(slot, { ...item, status: 'draft' }),
            slot ? 'Schedule publish' : 'Save as Draft',
        );
        assert.equal(
            draftActionLabel(slot, { ...item, status: 'scheduled' }),
            'Save changes',
        );
    }
});

void test('editing fields and selecting, changing or clearing a slot retains uploads', () => {
    const video = new File(['video'], 'clip.mp4', { type: 'video/mp4' });
    const cover = new File(['cover'], 'frame.jpg');
    const music = new File(['music'], 'song.mp3');
    const initial = newRow(1, ['instagram'], video).content;
    let draft = patchDraft({ cover, music })(initial);

    for (const changes of [
        { caption: 'Updated caption' },
        { link_label: 'Story link' },
        { platforms: ['instagram'] },
        { slot: '2026-12-17 10:00' },
        { slot: '2026-12-18 11:30' },
        { slot: null },
    ]) {
        draft = patchDraft(changes)(draft);
        assert.equal(draft.media, initial.media);
        assert.equal(draft.media[0], video);
        assert.equal(draft.cover, cover);
        assert.equal(draft.music, music);
    }
    assert.equal(draft.caption, 'Updated caption');
    assert.equal(draft.slot, null);
    assert.equal(initial.caption, '');
});

void test('carousel moves keep preview and upload order aligned in both directions', () => {
    const files = ['a', 'b', 'c', 'd', 'e', 'f'].map(
        (value) => new File([value], 'photo.jpg', { type: 'image/jpeg' }),
    );
    const original = syncDraftPreviews(new Map(), files);
    const moved = reorderFiles(files, 0, 5);
    const draft = patchDraft({ media: moved })(initialDraft(null));
    const previews = syncDraftPreviews(original, draft.media);
    const payload = batchPayload([
        { ...newRow(1, ['instagram']), content: draft },
    ]);
    const expected = [1, 2, 3, 4, 5, 0];
    assert.deepEqual(
        draft.media.map((file) => previews.get(file).url),
        expected.map((index) => original.get(files[index]).url),
    );
    for (const [position, index] of expected.entries()) {
        assert.equal(
            payload.uploads[payload.items[0].media[position]],
            files[index],
        );
    }
    const restored = reorderFiles(moved, 5, 0);
    files.forEach((file, index) => assert.equal(restored[index], file));
    syncDraftPreviews(previews, []);
});

void test('an outside drop, same tile or keyboard boundary leaves the original files untouched', () => {
    const first = new File(['a'], 'a.jpg');
    const last = new File(['b'], 'b.jpg');
    const files = Object.freeze([first, last]);
    for (const [from, to] of [
        [0, null],
        [1, 1],
        [0, -1],
        [1, 2],
        [2, 0],
    ]) {
        assert.equal(reorderFiles(files, from, to), null);
    }
    assert.equal(files[0], first);
    assert.equal(files[1], last);
});

void test('carousel reordering and additions reuse live URLs by file identity', () => {
    const first = new File(['a'], 'photo.jpg');
    const second = new File(['b'], 'photo.jpg');
    const third = new File(['c'], 'another.jpg');
    const original = syncDraftPreviews(new Map(), [first, second]);
    const a = original.get(first).url;
    const b = original.get(second).url;
    assert.notEqual(a, b);

    const reordered = syncDraftPreviews(
        original,
        reorderFiles([first, second], 1, 0),
    );
    const added = syncDraftPreviews(reordered, [second, first, third]);
    assert.equal(reordered.get(first).url, a);
    assert.equal(reordered.get(second).url, b);
    assert.equal(added.get(first).url, a);
    assert.equal(added.get(second).url, b);
    assert.ok(resolveObjectURL(a));
    assert.ok(resolveObjectURL(b));

    const remaining = syncDraftPreviews(added, [second, third]);
    assert.equal(resolveObjectURL(a), undefined);
    assert.ok(resolveObjectURL(b));
    syncDraftPreviews(remaining, []);
    assert.equal(resolveObjectURL(b), undefined);
    assert.equal(resolveObjectURL(added.get(third).url), undefined);
});

void test('changing cover and music retains the video URL until replacement or close', () => {
    const first = new File(['a'], 'clip.mp4');
    const second = new File(['b'], 'clip.mp4');
    const cover = new File(['image'], 'frame.jpg');
    const music = new File(['audio'], 'song.mp3');
    const original = syncDraftPreviews(new Map(), [first, null, null]);
    const url = original.get(first).url;
    const edited = syncDraftPreviews(original, [first, cover, music]);
    assert.equal(edited.get(first).url, url);
    assert.ok(resolveObjectURL(url));

    const replaced = syncDraftPreviews(edited, [second, cover, music]);
    assert.equal(resolveObjectURL(url), undefined);
    assert.equal(replaced.get(second).video, true);
    assert.notEqual(replaced.get(second).url, url);
    assert.equal(replaced.get(cover).url, edited.get(cover).url);
    assert.equal(replaced.get(music).url, edited.get(music).url);

    syncDraftPreviews(replaced, []);
    for (const preview of replaced.values()) {
        assert.equal(resolveObjectURL(preview.url), undefined);
    }
});
