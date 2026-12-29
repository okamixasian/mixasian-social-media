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
    if (!music) return null;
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
    if (!photo && typeof media !== 'string' && !media.size) {
        throw new PreparationError('Pilih video MP4 yang valid.');
    }
    return { media, music, photo };
}

function matches(a: Input, b: Input) {
    return a.media === b.media && a.music === b.music && a.photo === b.photo;
}

export type SubmitPrepared = (outputs: (File | null)[]) => string | void;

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
        let timeout: ReturnType<typeof setTimeout> | undefined;

        try {
            const requests = rows.map((data, index) => {
                prefix =
                    rows.length > 1
                        ? 'Item ' + (index + 1) + ' dari ' + rows.length + ': '
                        : '';
                try {
                    return resolveMusicInput(data, draft);
                } catch (error) {
                    if (error instanceof PreparationError) {
                        throw new PreparationError(prefix + error.message);
                    }
                    throw error;
                }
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
                prefix =
                    rows.length > 1
                        ? 'Item ' + (index + 1) + ' dari ' + rows.length + ': '
                        : '';
                const update = (label: string) => {
                    if (!signal.aborted) stage(prefix + label);
                };
                update('Menyiapkan media…');
                timeout = setTimeout(
                    () => controller.abort('timeout'),
                    5 * 60 * 1000,
                );
                session ??= await open(
                    signal,
                    requests.some((entry) => entry?.photo),
                );
                signal.throwIfAborted();
                const output = await session.render(
                    request.media,
                    request.music,
                    request.photo,
                    update,
                );
                clearTimeout(timeout);
                signal.throwIfAborted();
                if (!output.size || output.type !== 'video/mp4') {
                    throw new Error();
                }
                cache.push({ ...request, output });
                outputs.push(output);
            }

            if (signal.aborted) throw new Error();
            stage('');
            const problem = submit(outputs);
            if (problem) throw new PreparationError(problem);
        } catch (error) {
            if (active !== controller) return;
            active = null;
            stage('');
            fail(
                error instanceof PreparationError
                    ? error.message
                    : prefix +
                          (signal.reason === 'timeout'
                              ? 'Pemrosesan terlalu lama. Coba file yang lebih kecil atau perangkat lain.'
                              : 'Gagal menyiapkan video bermusik di browser. Periksa file atau gunakan fallback server.'),
            );
        } finally {
            clearTimeout(timeout);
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
