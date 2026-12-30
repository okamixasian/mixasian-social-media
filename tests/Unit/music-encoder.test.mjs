import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import { FFmpeg } from '@ffmpeg/ffmpeg';
import { encodeMusicVideo } from '../../resources/js/lib/music-encoder.ts';

void test(
    'single-thread WASM encodes a 15-second still and replaces a Reel soundtrack without changing video packets',
    { timeout: 120000 },
    async (t) => {
        const engine = new FFmpeg();
        t.after(() => engine.terminate());
        await engine.load({ threads: 1 });
        const logs = [];
        engine.on('log', ({ message }) => logs.push(message));
        const run = async (...args) =>
            assert.equal(
                await engine.exec(['-loglevel', 'error', ...args]),
                0,
                logs.slice(-5).join(' '),
            );
        await engine.writeFile(
            'story.jpg',
            await readFile('resources/test-content/story.jpg'),
        );
        await engine.writeFile(
            'source.mp4',
            await readFile('resources/test-content/reels.mp4'),
        );
        await run(
            '-i',
            'story.jpg',
            '-vf',
            'scale=720:1280',
            '-frames:v',
            '1',
            'still.png',
        );
        await run(
            '-f',
            'lavfi',
            '-i',
            'sine=frequency=440:duration=1',
            'song.wav',
        );
        await run('-i', 'song.wav', 'song.mp3');
        await run(
            '-i',
            'source.mp4',
            '-c:v',
            'copy',
            '-an',
            '-metadata:s:v:0',
            'rotate=90',
            'silent.mp4',
        );
        await run(
            '-f',
            'lavfi',
            '-i',
            'sine=frequency=520:duration=12',
            'long.wav',
        );
        await run(
            '-f',
            'lavfi',
            '-i',
            'sine=frequency=520:duration=0.25',
            'short.mp3',
        );
        await engine.writeFile('invalid.mp4', new Uint8Array([1, 2, 3]));
        await assert.rejects(
            encodeMusicVideo(
                engine,
                'invalid.mp4',
                'song.wav',
                false,
                true,
                () => {},
            ),
        );
        await engine.writeFile('invalid.wav', new Uint8Array([1, 2, 3]));
        await assert.rejects(
            encodeMusicVideo(
                engine,
                'source.mp4',
                'invalid.wav',
                false,
                true,
                () => {},
            ),
        );
        for (const [input, sound, photo] of [
            ['still.png', 'song.mp3', true],
            ['source.mp4', 'song.wav', false],
            ['silent.mp4', 'short.mp3', false],
            ['silent.mp4', 'long.wav', false],
        ]) {
            const output = await encodeMusicVideo(
                engine,
                input,
                sound,
                photo,
                sound.endsWith('.wav'),
                () => {},
                new AbortController().signal,
            ).catch((error) => {
                throw Error(error.message + ' ' + logs.slice(-6).join(' '));
            });
            assert.equal(output.type, 'video/mp4');
            const data = Buffer.from(await output.arrayBuffer());
            assert.equal(data.toString('ascii', 4, 8), 'ftyp');
            assert.ok(
                data.indexOf('moov') > 0 &&
                    data.indexOf('moov') < data.indexOf('mdat'),
            );
            assert.equal(data.indexOf('elst'), -1);
            assert.ok(data.includes('avc1') && data.includes('mp4a'));
            if (photo) {
                await run(
                    '-i',
                    'ready.mp4',
                    '-map',
                    '0:v',
                    '-c',
                    'copy',
                    '-f',
                    'framecrc',
                    'frames',
                );
                const frames = String(await engine.readFile('frames', 'utf8'))
                    .split('\n')
                    .filter((line) => line.startsWith('0,'));
                assert.equal(frames.length, 450);
            } else {
                for (const path of [input, 'ready.mp4']) {
                    await run(
                        '-i',
                        path,
                        '-map',
                        '0:v',
                        '-c',
                        'copy',
                        '-f',
                        'h264',
                        path + sound + '.h264',
                    );
                }
                assert.deepEqual(
                    await engine.readFile(input + sound + '.h264'),
                    await engine.readFile('ready.mp4' + sound + '.h264'),
                );
            }
            await engine.deleteFile('ready.mp4');
        }
    },
);

void test('invalid metadata, failed encoding and damaged or oversized output are rejected before upload', async () => {
    const video = {
        codec_type: 'video',
        codec_name: 'h264',
        duration: '2',
        pix_fmt: 'yuv420p',
    };
    const audio = {
        codec_type: 'audio',
        codec_name: 'aac',
        duration: '2',
        channels: 2,
        sample_rate: '48000',
    };
    const encode = async ({
        duration = '2',
        result = 0,
        output = [video, audio],
        bytes = new Uint8Array(12),
    } = {}) => {
        const reports = [[{ ...video, duration }], [audio], output];
        const engine = {
            ffprobe: async () => 0,
            readFile: async (path) =>
                path === 'probe.json'
                    ? JSON.stringify({ streams: reports.shift() })
                    : bytes,
            deleteFile: async () => true,
            exec: async (args) => {
                assert.equal(args[args.indexOf('-stream_loop') + 1], '0');
                assert.equal(args[args.indexOf('-t') + 1], '2');
                return result;
            },
        };
        return encodeMusicVideo(
            engine,
            'source.mp4',
            'music.wav',
            false,
            true,
            () => {},
        );
    };
    for (const duration of ['0', '-1', 'N/A', 'Infinity']) {
        await assert.rejects(encode({ duration }), /Unsupported video/);
    }
    await assert.rejects(encode({ result: 1 }), /Encoding failed/);
    await assert.rejects(encode({ output: [video] }), /Invalid video/);
    await assert.rejects(
        encode({ output: [video, { ...audio, duration: '1' }] }),
        /Invalid video/,
    );
    for (const bytes of [
        new Uint8Array(),
        new Uint8Array(12),
        { length: 48 * 1024 * 1024 + 1 },
    ]) {
        await assert.rejects(encode({ bytes }), /Invalid output/);
    }
});
