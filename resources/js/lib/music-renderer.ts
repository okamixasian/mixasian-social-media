import { FFmpeg, FFFSType } from '@ffmpeg/ffmpeg';
import workerUrl from '@ffmpeg/ffmpeg/worker?worker&url';
import coreUrl from '@ffmpeg/core?url';
import wasmUrl from '@ffmpeg/core/wasm?url';
import { encodeMusicVideo } from './music-encoder';

async function portrait(source: Blob, signal: AbortSignal) {
    const image = await createImageBitmap(source, {
        imageOrientation: 'from-image',
    });
    try {
        signal.throwIfAborted();
        const canvas = document.createElement('canvas');
        canvas.width = 720;
        canvas.height = 1280;
        const context = canvas.getContext('2d');
        if (!context || !image.width || !image.height) throw new Error();
        const scale = Math.min(
            canvas.width / image.width,
            canvas.height / image.height,
        );
        const width = image.width * scale;
        const height = image.height * scale;
        context.fillStyle = 'black';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(
            image,
            (canvas.width - width) / 2,
            (canvas.height - height) / 2,
            width,
            height,
        );
        return await new Promise<Blob>((resolve, reject) =>
            canvas.toBlob(
                (blob) => (blob ? resolve(blob) : reject(new Error())),
                'image/png',
            ),
        );
    } finally {
        image.close();
    }
}

async function sourceFile(input: File | string, signal: AbortSignal) {
    if (typeof input !== 'string') return input;
    const response = await fetch(input, {
        signal,
        mode: 'same-origin',
        redirect: 'error',
    });
    if (!response.ok) throw new Error();
    return response.blob();
}

// FFmpeg handles worker errors, but a failed structured clone fires messageerror instead.
class MusicProcessor extends FFmpeg {
    private worker?: Worker;

    shutdown() {
        this.worker?.removeEventListener('messageerror', this.terminate);
        this.worker = undefined;
        this.terminate();
    }

    protected override createWorker(url?: string) {
        const worker = super.createWorker(url);
        this.worker = worker;
        worker.addEventListener('messageerror', this.terminate, { once: true });
        return worker;
    }
}

export async function openRenderer(signal: AbortSignal) {
    signal.throwIfAborted();
    const engine = new MusicProcessor();
    let closed = false;
    let shim: string | null = null;
    const releaseShim = () => {
        if (shim) URL.revokeObjectURL(shim);
        shim = null;
    };
    const close = () => {
        if (closed) return;
        closed = true;
        releaseShim();
        signal.removeEventListener('abort', close);
        engine.shutdown();
    };
    signal.addEventListener('abort', close, { once: true });
    // Origin dev server bisa berbeda dari origin halaman Laravel.
    try {
        const worker = new URL(workerUrl, import.meta.url);
        shim =
            worker.origin === location.origin
                ? null
                : URL.createObjectURL(
                      new Blob(['import ' + JSON.stringify(worker.href)], {
                          type: 'text/javascript',
                      }),
                  );
        await engine.load(
            {
                classWorkerURL: shim ?? worker.href,
                coreURL: new URL(coreUrl, import.meta.url).href,
                wasmURL: new URL(wasmUrl, import.meta.url).href,
                threads: 1,
            },
            { signal },
        );
        await engine.createDir('/inputs', { signal });
    } catch (error) {
        close();
        throw error;
    } finally {
        releaseShim();
    }

    return {
        close,
        async render(
            media: File | string,
            music: File | string,
            photo: boolean,
            stage: (message: string) => void,
        ) {
            const source = await sourceFile(media, signal);
            const audio = await sourceFile(music, signal);
            signal.throwIfAborted();
            const picture = photo ? await portrait(source, signal) : source;
            signal.throwIfAborted();
            const wav =
                typeof music === 'string'
                    ? audio.type.includes('wav')
                    : /\.wav$/i.test(music.name);
            const imageName = photo ? 'still.png' : 'source.mp4';
            const audioName = wav ? 'track.wav' : 'track.mp3';
            // One sequential job per worker. WORKERFS reads the inputs without duplicating both files in MEMFS.
            if (!source.size || !audio.size) throw new Error('Empty media');
            const mounted = await engine.mount(
                FFFSType.WORKERFS,
                {
                    blobs: [
                        { name: imageName, data: picture },
                        { name: audioName, data: audio },
                    ],
                },
                '/inputs',
            );
            if (!mounted) throw new Error('Media mount failed');
            signal.throwIfAborted();
            const output = await encodeMusicVideo(
                engine,
                '/inputs/' + imageName,
                '/inputs/' + audioName,
                photo,
                wav,
                stage,
                signal,
            );
            await engine.deleteFile('ready.mp4', { signal });
            await engine.unmount('/inputs');
            return output;
        },
    };
}
