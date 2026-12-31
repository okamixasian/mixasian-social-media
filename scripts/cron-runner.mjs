import { execFile } from 'node:child_process';
import fs from 'node:fs';
import { createRequire } from 'node:module';
import os from 'node:os';
import path from 'node:path';
import { promisify } from 'node:util';

const execFileAsync = promisify(execFile);
const require = createRequire(import.meta.url);
const puppeteer = require('puppeteer');

const appUrl = (process.env.CRON_APP_URL ?? '').replace(/\/+$/, '');
const cronToken = process.env.CRON_TOKEN ?? '';

if (!appUrl || !cronToken) {
    console.error(
        'CRON_APP_URL and CRON_TOKEN environment variables are required.',
    );
    process.exit(1);
}

const MAX_ITERATIONS = 4;
const MAX_WAIT_RETRIES = 1;
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

async function passChallenge(page, healthUrl) {
    for (let attempt = 1; attempt <= 3; attempt++) {
        await page.goto(healthUrl, {
            waitUntil: 'networkidle2',
            timeout: 45000,
        });
        const text = await page
            .$eval('body', (element) => element.textContent ?? '')
            .catch(() => '');
        if (text.includes('"status"') && text.includes('"ok"')) {
            return;
        }
        await sleep(3000);
    }

    throw new Error('Could not pass host challenge on /_cron/health.');
}

async function postCron(page, endpoint) {
    const response = await page.evaluate(
        async ({ url, token }) => {
            const res = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Cron-Token': token,
                },
            });
            const body = await res.text();
            return { ok: res.ok, status: res.status, body };
        },
        { url: endpoint, token: cronToken },
    );

    let data;
    try {
        data = JSON.parse(response.body);
    } catch {
        throw new Error(
            `Unexpected non-JSON response from ${endpoint} (HTTP ${response.status}).`,
        );
    }

    if (!response.ok) {
        throw new Error(
            `Cron endpoint failed at ${endpoint} (HTTP ${response.status}, status=${data?.status ?? 'error'}).`,
        );
    }

    return data;
}

async function ensureFfmpeg() {
    try {
        await execFileAsync('ffmpeg', ['-version']);
        return;
    } catch {
        console.log('Installing ffmpeg for pending music video render...');
    }

    await execFileAsync('sudo', ['apt-get', 'update', '-qq']);
    await execFileAsync('sudo', ['apt-get', 'install', '-y', '-qq', 'ffmpeg']);
}

async function downloadToFile(url, targetPath) {
    const parsed = new URL(url);
    if (parsed.protocol !== 'https:') {
        throw new Error('Refusing to download non-HTTPS media URL.');
    }

    const res = await fetch(url);
    if (!res.ok) {
        throw new Error(`Failed to download media asset (HTTP ${res.status}).`);
    }

    const buffer = Buffer.from(await res.arrayBuffer());
    fs.writeFileSync(targetPath, buffer);
}

async function renderMusicVideo(job) {
    const tempDir = fs.mkdtempSync(path.join(os.tmpdir(), 'mixasian-render-'));
    const safeExt = /^[a-z0-9]{1,8}$/i.test(job.media_ext ?? '')
        ? job.media_ext
        : job.photo
          ? 'jpg'
          : 'mp4';
    const musicExt = job.music_mime === 'audio/mpeg' ? 'mp3' : 'wav';
    const localMedia = path.join(tempDir, `media.${safeExt}`);
    const localMusic = path.join(tempDir, `music.${musicExt}`);
    const localOutput = path.join(tempDir, 'output.mp4');

    try {
        await downloadToFile(job.media_url, localMedia);
        await downloadToFile(job.music_url, localMusic);

        const args = [
            '-hide_banner',
            '-loglevel',
            'error',
            '-nostdin',
            '-protocol_whitelist',
            'file',
            ...(job.photo
                ? [
                      '-f',
                      'image2',
                      '-pattern_type',
                      'none',
                      '-loop',
                      '1',
                      '-framerate',
                      '30',
                  ]
                : ['-f', 'mov']),
            '-i',
            localMedia,
            '-protocol_whitelist',
            'file',
            '-stream_loop',
            '-1',
            '-f',
            job.music_mime === 'audio/mpeg' ? 'mp3' : 'wav',
            '-i',
            localMusic,
            '-map',
            '0:V:0',
            '-map',
            '1:a:0',
            ...(job.photo
                ? [
                      '-filter_threads',
                      '1',
                      '-vf',
                      'scale=720:1280:force_original_aspect_ratio=decrease:force_divisible_by=2,pad=720:1280:(ow-iw)/2:(oh-ih)/2,setsar=1',
                      '-c:v',
                      'libx264',
                      '-preset',
                      'veryfast',
                      '-threads',
                      '2',
                      '-pix_fmt',
                      'yuv420p',
                      '-t',
                      '15',
                  ]
                : ['-c:v', 'copy']),
            '-c:a',
            'aac',
            '-b:a',
            '128k',
            '-ar',
            '48000',
            '-ac',
            '2',
            '-shortest',
            '-movflags',
            '+faststart',
            '-use_editlist',
            '0',
            localOutput,
        ];

        await execFileAsync('ffmpeg', args, { timeout: 120000 });

        const output = fs.readFileSync(localOutput);
        if (output.length === 0) {
            throw new Error(
                `FFmpeg produced empty output for item ${job.item_id}.`,
            );
        }

        const uploadRes = await fetch(job.upload_url, {
            method: 'PUT',
            headers: job.upload_headers ?? { 'Content-Type': 'video/mp4' },
            body: output,
        });

        if (!uploadRes.ok) {
            throw new Error(
                `Failed to upload rendered video for item ${job.item_id} (HTTP ${uploadRes.status}).`,
            );
        }

        console.log(
            JSON.stringify({
                rendered_item_id: job.item_id,
                bytes: output.length,
            }),
        );
    } finally {
        fs.rmSync(tempDir, { recursive: true, force: true });
    }
}

async function run() {
    const browser = await puppeteer.launch({
        headless: true,
        args: ['--no-sandbox', '--disable-setuid-sandbox'],
    });
    let renderFailures = 0;

    try {
        const page = await browser.newPage();
        await page.setUserAgent(
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/135.0.0.0 Safari/537.36',
        );

        await passChallenge(page, `${appUrl}/_cron/health`);

        const pending = await postCron(page, `${appUrl}/_cron/pending-renders`);
        const renders = Array.isArray(pending.renders) ? pending.renders : [];
        if (renders.length > 0) {
            await ensureFfmpeg();
            for (const job of renders) {
                try {
                    await renderMusicVideo(job);
                } catch (error) {
                    renderFailures++;
                    console.error(
                        `Render failed for item ${job?.item_id ?? 'unknown'}: ${error instanceof Error ? error.message : 'unknown error'}`,
                    );
                }
            }
        }

        let waitsUsed = 0;
        for (let iteration = 1; iteration <= MAX_ITERATIONS; iteration++) {
            const data = await postCron(page, `${appUrl}/_cron/run`);

            console.log(
                JSON.stringify({
                    iteration,
                    status: data.status,
                    duration_ms: data.duration_ms,
                    publish: data.publish,
                    confirm: data.confirm,
                    insights: data.insights,
                    has_more: data.has_more,
                    retry_after_seconds: data.retry_after_seconds,
                }),
            );

            if (data.has_more && iteration < MAX_ITERATIONS) {
                await sleep(2000);
                continue;
            }

            if (
                data.retry_after_seconds > 0 &&
                waitsUsed < MAX_WAIT_RETRIES &&
                iteration < MAX_ITERATIONS
            ) {
                waitsUsed++;
                const waitMs = Math.min(data.retry_after_seconds, 65) * 1000;
                console.log(
                    `Waiting ${waitMs}ms for Instagram container readiness...`,
                );
                await sleep(waitMs);
                continue;
            }

            break;
        }

        try {
            const reports = await postCron(page, `${appUrl}/_cron/reports`);
            console.log(
                JSON.stringify({
                    reports: {
                        status: reports.status,
                        processed: reports.processed,
                        duration_ms: reports.duration_ms,
                    },
                }),
            );
        } catch (error) {
            renderFailures++;
            console.error(
                `Reports cron failed: ${error instanceof Error ? error.message : 'unknown error'}`,
            );
        }
    } finally {
        await browser.close();
    }

    if (renderFailures > 0) {
        process.exit(1);
    }
}

run().catch((error) => {
    console.error(
        error instanceof Error ? error.message : 'Cron runner failed.',
    );
    process.exit(1);
});
