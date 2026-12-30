import type { DraftForm } from '@/hooks/use-content-editor';
import type { ClientDraft } from '@/types/client-content';
import type { openRenderer } from './music-renderer';

type Source = File | string;
type Input = { media: Source; music: Source; photo: boolean };
type Result = Input & { output: File };
type RenderSession = Awaited<ReturnType<typeof openRenderer>>;

export class PreparationError extends Error {}

async function browserRenderer(signal: AbortSignal, needsPhoto: boolean) {
    if (
        typeof WebAssembly !== 'object' ||
        typeof Worker !== 'function' ||
        typeof signal.throwIfAborted !== 'function' ||
        (needsPhoto && typeof createImageBitmap !== 'function')
    ) {
        throw new PreparationError(
            'Browser Anda tidak mendukung pemrosesan musik. Gunakan browser lain atau hapus musik.',
        );
    }
    const { openRenderer } = await import('./music-renderer');
    signal.throwIfAborted();
    return openRenderer(signal);
}

export function resolveMusicInput(
    data: DraftForm,
    draft?: ClientDraft,
): Input | null {
    if (data.format === 'feed') return null;
    const saved = draft?.format === data.format ? draft : undefined;
    const music =
        data.music ?? (data.remove_music ? undefined : saved?.music?.url);
    if (!music || (!data.music && !data.media.length && saved?.musicVideoReady))
        return null;
    const media = data.media[0] ?? saved?.media[0]?.url;
    if (!media) {
        throw new PreparationError(
            'Pilih foto atau video sebelum menambahkan musik.',
        );
    }
    if (
        data.music &&
        (!/\.(wav|mp3)$/i.test(data.music.name) ||
            !data.music.size ||
            data.music.size > 8 * 1024 * 1024)
    ) {
        throw new PreparationError('Pilih file MP3 atau WAV maksimal 8 MB.');
    }
    if (typeof media !== 'string' && !media.size) {
        throw new PreparationError('Pilih foto atau video yang tidak kosong.');
    }
    const photo =
        typeof media === 'string'
            ? !saved?.media[0]?.video
            : !/\.mp4$/i.test(media.name);
    if (
        photo &&
        (data.format !== 'story' ||
            (typeof media !== 'string' &&
                (!/\.(jpe?g|png|webp)$/i.test(media.name) ||
                    media.size > 8 * 1024 * 1024)))
    ) {
        throw new PreparationError(
            'Gunakan video MP4 atau foto Story maksimal 8 MB.',
        );
    }
    if (!photo && typeof media !== 'string' && media.size > 48 * 1024 * 1024) {
        throw new PreparationError('Pilih video MP4 maksimal 48 MB.');
    }
    return { media, music, photo };
}

function matches(a: Input, b: Input) {
    return a.media === b.media && a.music === b.music && a.photo === b.photo;
}

export type SubmitPrepared = (
    outputs: (File | null)[],
    finish: () => void,
) => string | void;

function failureMessage(stage: string, timedOut: boolean) {
    switch (stage) {
        case 'Memuat pemroses video…':
            return 'Gagal memuat pemroses video. Silakan coba lagi.';
        case 'Memeriksa video…':
            if (timedOut) return 'Pemeriksaan video terlalu lama. Coba lagi.';
            return 'Gagal membaca video. Pilih MP4 H.264 atau HEVC yang valid.';
        case 'Memeriksa musik…':
            if (timedOut) return 'Pemeriksaan musik terlalu lama. Coba lagi.';
            return 'Gagal membaca musik. Pilih file MP3 atau WAV yang valid.';
        case 'Menambahkan musik…':
            return timedOut
                ? 'Penambahan musik terlalu lama. Coba file media yang lebih kecil.'
                : 'Gagal menambahkan musik. Periksa file video dan audio.';
        case 'Menyelesaikan video…':
            return 'Gagal menyelesaikan video. Periksa media dan coba lagi.';
        case 'Mengunggah…':
            return 'Gagal memulai unggahan. Silakan coba lagi.';
        default:
            return timedOut
                ? 'Pemrosesan terlalu lama. Coba file yang lebih kecil atau perangkat lain.'
                : 'Gagal menyiapkan video bermusik di browser. Periksa file atau gunakan fallback server.';
    }
}

const preparationLimit = 5 * 60 * 1000;

export function musicPreparation(open = browserRenderer) {
    let cache: Result[] = [];
    let active: AbortController | null = null;

    function cancel() {
        active?.abort();
        active = null;
    }

    function prune(rows: DraftForm[], draft?: ClientDraft) {
        cache = cache.filter(({ media, music }) =>
            rows.some(
                (row) =>
                    row.format !== 'feed' &&
                    (row.media[0] ?? draft?.media[0]?.url) === media &&
                    (row.music ?? (!row.remove_music && draft?.music?.url)) ===
                        music,
            ),
        );
    }

    async function start(
        rows: DraftForm[],
        draft: ClientDraft | undefined,
        stage: (label: string) => void,
        submit: SubmitPrepared,
        fail: (message: string) => void,
    ) {
        if (active) return;
        const controller = new AbortController();
        active = controller;
        const { signal } = controller;
        let session: RenderSession | undefined;
        let prefix = '';
        let phase = 'Menyiapkan media…';
        const finish = () => {
            if (active === controller) active = null;
        };
        const update = (label: string) => {
            if (active !== controller || signal.aborted) return;
            phase = label;
            stage(prefix + label);
        };
        const itemPrefix = (index: number) =>
            rows.length > 1
                ? 'Item ' + (index + 1) + ' dari ' + rows.length + ': '
                : '';

        try {
            const requests = rows.map((data, index) => {
                prefix = itemPrefix(index);
                return resolveMusicInput(data, draft);
            });
            const outputs: (File | null)[] = [];
            for (const [index, request] of requests.entries()) {
                if (!request) {
                    outputs.push(null);
                    continue;
                }
                const cached = cache.find((entry) => matches(entry, request));
                if (cached) {
                    outputs.push(cached.output);
                    continue;
                }

                prefix = itemPrefix(index);
                update('Menyiapkan media…');
                const run = async () => {
                    if (!session) {
                        update('Memuat pemroses video…');
                        const opened = await open(
                            signal,
                            requests.some((entry) => entry?.photo),
                        );
                        if (signal.aborted) {
                            opened.close();
                            signal.throwIfAborted();
                        }
                        session = opened;
                    }
                    update('Menyiapkan media…');
                    return session.render(
                        request.media,
                        request.music,
                        request.photo,
                        update,
                    );
                };
                let stop!: () => void;
                const interrupted = new Promise<never>((_, reject) => {
                    stop = () => reject(signal.reason);
                    signal.addEventListener('abort', stop, { once: true });
                });
                const timeout = setTimeout(
                    () => controller.abort('timeout'),
                    preparationLimit,
                );
                try {
                    const output = await Promise.race([run(), interrupted]);
                    signal.throwIfAborted();
                    if (!output.size || output.type !== 'video/mp4') {
                        throw new Error('Invalid output');
                    }
                    cache.push({ ...request, output });
                    outputs.push(output);
                } finally {
                    clearTimeout(timeout);
                    signal.removeEventListener('abort', stop);
                }
            }

            signal.throwIfAborted();
            // Lepas memori WASM sebelum membangun unggahan.
            session?.close();
            session = undefined;
            prefix = '';
            phase = 'Mengunggah…';
            stage('');
            const problem = submit(outputs, finish);
            if (problem) throw new PreparationError(problem);
        } catch (error) {
            if (active !== controller) return;
            finish();
            stage('');
            if (import.meta.env?.DEV) {
                console.warn('Media preparation stopped', {
                    phase,
                    timeout: signal.reason === 'timeout',
                    kind: error instanceof Error ? error.name : 'interrupted',
                });
            }
            fail(
                error instanceof PreparationError
                    ? error.message
                    : prefix +
                          failureMessage(phase, signal.reason === 'timeout'),
            );
        } finally {
            session?.close();
        }
    }

    return {
        start,
        cancel,
        prune,
        finish: () => {
            active = null;
        },
    };
}
