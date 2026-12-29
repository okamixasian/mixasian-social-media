import assert from 'node:assert/strict';
import test from 'node:test';
import {
    PreparationError,
    musicPreparation,
    resolveMusicInput,
} from '../../resources/js/lib/music-preparation.ts';

function form(overrides = {}) {
    return {
        format: 'reels',
        title: 'Test',
        caption: '',
        link_label: '',
        platforms: ['instagram'],
        slot: '',
        media: [],
        cover: null,
        music: null,
        remove_cover: false,
        remove_music: false,
        remove_media_indexes: [],
        ...overrides,
    };
}

function file(name, type, size = 1024) {
    return new File([new Uint8Array(size)], name, { type });
}

void test('resolveMusicInput skips feed and items without music', () => {
    assert.equal(resolveMusicInput(form({ format: 'feed' })), null);
    assert.equal(resolveMusicInput(form()), null);
});

void test('resolveMusicInput validates media presence and music format/size', () => {
    assert.throws(
        () =>
            resolveMusicInput(form({ music: file('track.mp3', 'audio/mpeg') })),
        PreparationError,
    );
    assert.throws(
        () =>
            resolveMusicInput(
                form({
                    media: [file('clip.mp4', 'video/mp4')],
                    music: file('bad.ogg', 'audio/ogg'),
                }),
            ),
        PreparationError,
    );
    assert.throws(
        () =>
            resolveMusicInput(
                form({
                    media: [file('clip.mp4', 'video/mp4')],
                    music: file('huge.mp3', 'audio/mpeg', 9 * 1024 * 1024),
                }),
            ),
        PreparationError,
    );
});

void test('resolveMusicInput accepts reels video and story photo with music', () => {
    const reels = resolveMusicInput(
        form({
            media: [file('clip.mp4', 'video/mp4')],
            music: file('song.mp3', 'audio/mpeg'),
        }),
    );
    assert.equal(reels?.photo, false);

    const storyPhoto = resolveMusicInput(
        form({
            format: 'story',
            media: [file('photo.jpg', 'image/jpeg')],
            music: file('song.wav', 'audio/wav'),
        }),
    );
    assert.equal(storyPhoto?.photo, true);

    assert.throws(
        () =>
            resolveMusicInput(
                form({
                    format: 'reels',
                    media: [file('photo.jpg', 'image/jpeg')],
                    music: file('song.mp3', 'audio/mpeg'),
                }),
            ),
        PreparationError,
    );
});

void test('musicPreparation caches successful output and reports errors cleanly', async () => {
    let calls = 0;
    const output = file('music.mp4', 'video/mp4', 2048);
    const prep = musicPreparation(async () => ({
        close() {},
        async render() {
            calls += 1;
            return output;
        },
    }));

    const row = form({
        media: [file('clip.mp4', 'video/mp4')],
        music: file('song.mp3', 'audio/mpeg'),
    });

    const submitted = [];
    await prep.start(
        [row],
        undefined,
        () => {},
        (outputs) => {
            submitted.push(outputs);
        },
        (message) => {
            assert.fail(message);
        },
    );
    prep.finish();

    await prep.start(
        [row],
        undefined,
        () => {},
        (outputs) => {
            submitted.push(outputs);
        },
        (message) => {
            assert.fail(message);
        },
    );
    prep.finish();

    assert.equal(calls, 1);
    assert.equal(submitted.length, 2);
    assert.equal(submitted[0][0], output);
    assert.equal(submitted[1][0], output);

    const failing = musicPreparation(async () => {
        throw new Error('OOM');
    });
    let errorMessage = '';
    await failing.start(
        [row],
        undefined,
        () => {},
        () => {},
        (message) => {
            errorMessage = message;
        },
    );
    assert.match(errorMessage, /fallback server/i);
});
