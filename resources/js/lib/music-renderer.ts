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

export async function openRenderer(signal: AbortSignal) {
    const engine = new FFmpeg();
    const close = () => {
        signal.removeEventListener('abort', close);
        engine.terminate();
    };
    signal.throwIfAborted();
    signal.addEventListener('abort', close, { once: true });
    // Origin dev server bisa berbeda dari origin halaman Laravel.
    const worker = new URL(workerUrl, import.meta.url);
    const shim =
        worker.origin === location.origin
            ? null
            : URL.createObjectURL(
                  new Blob(['import ' + JSON.stringify(worker.href)], {
                      type: 'text/javascript',
                  }),
              );
    try {
        await engine.load({
            classWorkerURL: shim ?? worker.href,
            coreURL: new URL(coreUrl, import.meta.url).href,
            wasmURL: new URL(wasmUrl, import.meta.url).href,
            threads: 1,
        });
        await engine.createDir('/inputs');
    } catch (error) {
        close();
        throw error;
    } finally {
        if (shim) URL.revokeObjectURL(shim);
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
            await engine.mount(
                FFFSType.WORKERFS,
                {
                    blobs: [
                        { name: imageName, data: picture },
                        { name: audioName, data: audio },
                    ],
                },
                '/inputs',
            );
            const output = await encodeMusicVideo(
                engine,
                '/inputs/' + imageName,
                '/inputs/' + audioName,
                photo,
                wav,
                stage,
            );
            await engine.deleteFile('ready.mp4');
            await engine.unmount('/inputs');
            return output;
        },
    };
}
