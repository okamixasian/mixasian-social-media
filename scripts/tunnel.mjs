import { spawn } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';

const ENV_PATH = path.resolve(process.cwd(), '.env');
const TUNNEL_URL_PATTERN = /https:\/\/[a-z0-9-]+\.trycloudflare\.com/i;
const APP_URL_LINE_PATTERN = /^APP_URL=.*$/m;

const HOST_HEADER =
    process.env.TUNNEL_HOST_HEADER || 'mixasian-social-media.test';
const TARGET_URL = process.env.TUNNEL_TARGET_URL || 'http://127.0.0.1:80';

let originalAppUrlLine = null;
let envUpdated = false;
let currentTunnelUrl = null;
let shuttingDown = false;

function readEnv() {
    if (!fs.existsSync(ENV_PATH)) {
        console.warn(
            '[tunnel] File .env tidak ditemukan, melewati update APP_URL.',
        );
        return null;
    }

    return fs.readFileSync(ENV_PATH, 'utf8');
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
        fs.writeFileSync(
            ENV_PATH,
            content.replace(APP_URL_LINE_PATTERN, nextLine),
            'utf8',
        );
    } else {
        originalAppUrlLine = null;
        const separator =
            content.endsWith('\n') || content.length === 0 ? '' : '\n';
        fs.writeFileSync(
            ENV_PATH,
            `${content}${separator}${nextLine}\n`,
            'utf8',
        );
    }

    envUpdated = true;
    console.log(`[tunnel] APP_URL di .env diperbarui ke: ${url}`);

    const clearConfig = spawn('php', ['artisan', 'config:clear'], {
        stdio: 'inherit',
    });
    clearConfig.on('error', (error) => {
        console.warn(
            `[tunnel] Gagal menjalankan php artisan config:clear: ${error.message}`,
        );
    });
}

function restoreAppUrl() {
    if (!envUpdated || !fs.existsSync(ENV_PATH)) {
        return;
    }

    const content = fs.readFileSync(ENV_PATH, 'utf8');

    if (originalAppUrlLine !== null) {
        fs.writeFileSync(
            ENV_PATH,
            content.replace(APP_URL_LINE_PATTERN, originalAppUrlLine),
            'utf8',
        );
        console.log(
            `[tunnel] APP_URL di .env dikembalikan ke: ${originalAppUrlLine.replace(/^APP_URL=/, '')}`,
        );
    }

    envUpdated = false;
}

const cloudflaredArgs = [
    'tunnel',
    '--url',
    TARGET_URL,
    '--http-host-header',
    HOST_HEADER,
];
const child =
    process.platform === 'win32'
        ? spawn(
              process.env.ComSpec || 'cmd.exe',
              ['/d', '/s', '/c', 'cloudflared', ...cloudflaredArgs],
              {
                  stdio: ['ignore', 'pipe', 'pipe'],
              },
          )
        : spawn('cloudflared', cloudflaredArgs, {
              stdio: ['ignore', 'pipe', 'pipe'],
          });

function handleOutput(chunk) {
    const text = chunk.toString();

    for (const line of text.split(/\r?\n/)) {
        if (!line) {
            continue;
        }

        if (line.toLowerCase().includes('trycloudflare.com')) {
            console.log(line);
        }

        if (currentTunnelUrl === null) {
            const match = line.match(TUNNEL_URL_PATTERN);
            if (match) {
                currentTunnelUrl = match[0];
                console.log(`[tunnel] URL aktif: ${currentTunnelUrl}`);
                updateAppUrl(currentTunnelUrl);
            }
        }
    }
}

child.stdout.on('data', handleOutput);
child.stderr.on('data', handleOutput);

child.on('error', (error) => {
    console.error(`[tunnel] Gagal menjalankan cloudflared: ${error.message}`);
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
