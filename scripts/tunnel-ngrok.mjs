import { spawn } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';

const ENV_PATH = path.resolve(process.cwd(), '.env');
const APP_URL_LINE_PATTERN = /^APP_URL=.*$/m;
const NGROK_URL_PATTERN =
    /https:\/\/[a-z0-9.-]+\.ngrok(?:-free)?\.(?:app|dev|io)/i;

const HOST_HEADER =
    process.env.TUNNEL_HOST_HEADER || 'mixasian-social-media.test';
const TARGET_PORT = process.env.TUNNEL_TARGET_PORT || '80';

let originalAppUrlLine = null;
let envUpdated = false;
let currentTunnelUrl = null;
let shuttingDown = false;

function readEnv() {
    if (!fs.existsSync(ENV_PATH)) {
        console.warn(
            '[tunnel-ngrok] File .env tidak ditemukan, melewati update APP_URL.',
        );
        return null;
    }

    return fs.readFileSync(ENV_PATH, 'utf8');
}

function writeEnvAtomic(content) {
    const tempPath = `${ENV_PATH}.tmp-${process.pid}`;
    fs.writeFileSync(tempPath, content, 'utf8');
    fs.renameSync(tempPath, ENV_PATH);
}

function updateAppUrl(url) {
    const content = readEnv();
    if (content === null) {
        return;
    }

    const match = content.match(APP_URL_LINE_PATTERN);
    const nextLine = `APP_URL=${url}`;

    if (match) {
        originalAppUrlLine = match[0];
        if (match[0] === nextLine) {
            return;
        }
        writeEnvAtomic(content.replace(APP_URL_LINE_PATTERN, nextLine));
    } else {
        originalAppUrlLine = null;
        const separator =
            content.endsWith('\n') || content.length === 0 ? '' : '\n';
        writeEnvAtomic(`${content}${separator}${nextLine}\n`);
    }

    envUpdated = true;
    console.log(`[tunnel-ngrok] APP_URL di .env diperbarui ke: ${url}`);

    const clearConfig = spawn('php', ['artisan', 'config:clear'], {
        stdio: 'inherit',
    });
    clearConfig.on('error', (error) => {
        console.warn(
            `[tunnel-ngrok] Gagal menjalankan php artisan config:clear: ${error.message}`,
        );
    });
}

function restoreAppUrl() {
    if (!envUpdated || !fs.existsSync(ENV_PATH)) {
        return;
    }

    const content = fs.readFileSync(ENV_PATH, 'utf8');

    if (originalAppUrlLine !== null) {
        writeEnvAtomic(
            content.replace(APP_URL_LINE_PATTERN, originalAppUrlLine),
        );
        console.log(
            `[tunnel-ngrok] APP_URL di .env dikembalikan ke: ${originalAppUrlLine.replace(/^APP_URL=/, '')}`,
        );
    }

    envUpdated = false;
}

const ngrokArgs = [
    'http',
    TARGET_PORT,
    `--host-header=${HOST_HEADER}`,
    '--log=stdout',
    '--log-format=json',
];

const child = spawn('ngrok', ngrokArgs, {
    stdio: ['ignore', 'pipe', 'pipe'],
});

function extractTunnelUrl(line) {
    try {
        const entry = JSON.parse(line);
        if (
            entry?.msg === 'started tunnel' &&
            typeof entry.url === 'string' &&
            entry.url.startsWith('https://')
        ) {
            return entry.url;
        }
    } catch {
        // Fallback jika ngrok mengeluarkan baris log non-JSON
    }

    const match = line.match(NGROK_URL_PATTERN);
    return match ? match[0] : null;
}

function handleOutput(chunk) {
    const text = chunk.toString();

    for (const line of text.split(/\r?\n/)) {
        if (!line) {
            continue;
        }

        if (currentTunnelUrl === null) {
            const url = extractTunnelUrl(line);
            if (url) {
                currentTunnelUrl = url;
                console.log(`[tunnel-ngrok] URL aktif: ${currentTunnelUrl}`);
                updateAppUrl(currentTunnelUrl);
            }
        }
    }
}

child.stdout.on('data', handleOutput);
child.stderr.on('data', (chunk) => {
    const text = chunk.toString().trim();
    if (text) {
        console.error(text);
    }
});

child.on('error', (error) => {
    console.error(`[tunnel-ngrok] Gagal menjalankan ngrok: ${error.message}`);
    process.exit(1);
});

child.on('close', (code) => {
    restoreAppUrl();
    process.exit(code ?? 0);
});

function shutdown() {
    if (shuttingDown) {
        return;
    }
    shuttingDown = true;
    child.kill('SIGINT');
}

process.on('SIGINT', shutdown);
process.on('SIGTERM', shutdown);
