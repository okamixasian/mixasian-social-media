import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    batchPayload,
    uploadProblem,
    mb,
} from '../../resources/js/lib/bulk-schedule.ts';
import { contentUpload } from '../../resources/js/lib/content-upload.ts';
import { musicPreparation } from '../../resources/js/lib/music-preparation.ts';

void test('source, music and cover count towards the 48 MB limit before submission', () => {
    const file = (size) => ({ size: size * mb });
    const row = {
        content: {
            format: 'reels',
            media: [file(24)],
            music: file(20),
            cover: file(4),
            platforms: ['facebook', 'instagram'],
        },
    };
    const limits = { files: 5, items: 2 };
    assert.equal(uploadProblem(batchPayload([row]), limits), '');
    row.content.cover = file(5);
    assert.match(
        uploadProblem(batchPayload([row]), limits),
        /Konten 1 melebihi 48 MB/,
    );
});

function fixture(t) {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const requests = [],
        failures = [],
        labels = [],
        validations = [],
        successes = [];
    let finishes = 0,
        cancelled = 0;
    const upload = contentUpload();
    function send(
        done = () => {},
        post = (events) => {
            requests.push(events);
            events.onCancelToken({
                cancel: () => {
                    cancelled++;
                    events.onCancel();
                    events.onFinish();
                },
            });
        },
    ) {
        upload.send(post, {
            destination: 'Content',
            fail: (message) => failures.push(message),
            progress: (label) => labels.push(label),
            onSuccess: (page) => successes.push(page),
            onError: (messages) => validations.push(messages),
            finish() {
                finishes++;
                done();
            },
        });
    }
    return {
        send,
        requests,
        failures,
        labels,
        validations,
        successes,
        dispose: upload.dispose,
        counts: () => [finishes, cancelled],
    };
}

void test('bytes uploaded are distinct from saving and only a successful response closes the dialog', (t) => {
    const f = fixture(t);
    f.send();
    f.send();
    const [first] = f.requests;
    assert.equal(f.requests.length, 1);
    t.mock.timers.tick(250000);
    first.onProgress({ loaded: 61, total: 100 });
    t.mock.timers.tick(250000);
    first.onProgress({ loaded: 100, total: 100 });
    t.mock.timers.tick(250000);
    assert.deepEqual(f.labels, [
        'Uploading…',
        'Uploading… 61%',
        'Saving content…',
    ]);
    assert.equal(f.successes.length, 0);
    first.onSuccess('saved');
    first.onFinish();
    t.mock.timers.tick(300000);
    assert.deepEqual(f.counts(), [1, 0]);
    assert.deepEqual(f.successes, ['saved']);
    assert.deepEqual(f.failures, []);
    assert.equal(f.labels.at(-1), '');
});

for (const [status, reason] of [
    [413, /limit/],
    [419, /expired/],
    [422, /rejected/],
    [500, /500/],
    [502, /502/],
    [503, /503/],
    [504, /504/],
    [200, /Unexpected/],
    ['network', /Connection lost/],
    ['cancel', /interrupted/],
    ['unconfirmed', /confirm/],
]) {
    void test(
        'upload ' +
            status +
            ' permits explicit retry and ignores old callbacks',
        (t) => {
            const f = fixture(t);
            f.send();
            const [first] = f.requests;
            if (status === 'network') first.onNetworkError();
            else if (status === 'cancel') first.onCancel();
            else if (typeof status === 'number')
                first.onHttpException({ status });
            first.onFinish();
            assert.match(f.failures[0], reason);
            assert.equal(f.requests.length, 1);
            f.send();
            first.onSuccess('late');
            first.onFinish();
            f.send();
            assert.equal(f.requests.length, 2);
            f.requests[1].onSuccess('ok');
            f.requests[1].onFinish();
            assert.deepEqual(f.successes, ['ok']);
            assert.deepEqual(f.counts(), [2, 0]);
        },
    );
}

void test('a timeout cancels the exact request, leaves inputs and never retries automatically', (t) => {
    const f = fixture(t);
    f.send();
    const [first] = f.requests;
    first.onProgress({ loaded: 100, total: 100 });
    t.mock.timers.tick(300000);
    assert.match(f.failures[0], /timed out.*Check Content/);
    assert.deepEqual(f.counts(), [1, 1]);
    assert.equal(f.requests.length, 1);
    f.send();
    first.onSuccess('late');
    first.onFinish();
    f.dispose();
    t.mock.timers.tick(300000);
    assert.deepEqual(f.counts(), [1, 2]);
    assert.deepEqual(f.successes, []);
    assert.equal(f.failures.length, 1);
});

void test('Inertia before veto and setup exception do not leave a lock', (t) => {
    const f = fixture(t);
    f.send(undefined, () => {});
    f.send(undefined, () => {
        throw new Error('private details');
    });
    assert.deepEqual(f.counts(), [2, 0]);
    assert.equal(f.failures.length, 2);
    f.failures.forEach((message) => assert.match(message, /did not start/));
});

void test('two-platform Reel is prepared once and reused after validation, network errors and slot edits', async (t) => {
    const f = fixture(t);
    const source = new File(['src'], 'video.mp4');
    const audio = new File(['track'], 'music.mp3');
    const output = new File(['result'], 'music.mp4', { type: 'video/mp4' });
    const data = {
        platforms: ['facebook', 'instagram'],
        media: [source],
        music: audio,
        format: 'reels',
        caption: 'Original',
    };
    let renders = 0;
    const prep = musicPreparation(async () => ({
        render: async () => {
            renders++;
            return output;
        },
        close() {},
    }));
    const start = () =>
        prep.start(
            [data],
            undefined,
            () => {},
            ([rendered], done) => {
                assert.equal(rendered, output);
                f.send(done);
            },
            assert.fail,
        );
    await start();
    f.requests[0].onError({ slot: 'Booked' });
    await start();
    assert.equal(f.requests.length, 1);
    f.requests[0].onFinish();
    data.caption = 'Edited';
    data.slot = '2027-01-01 14:00';
    prep.prune([data]);
    await start();
    f.requests[1].onNetworkError();
    f.requests[1].onFinish();
    await start();
    f.requests[2].onSuccess('ok');
    f.requests[2].onFinish();
    assert.equal(renders, 1);
    assert.deepEqual(f.validations, [{ slot: 'Booked' }]);
    assert.deepEqual(f.successes, ['ok']);
    assert.equal(data.media[0], source);
    assert.equal(data.music, audio);
});
