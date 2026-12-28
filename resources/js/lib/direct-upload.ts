import type { ContentFormat } from '@/types/client-content';

export type UploadedMediaMeta = {
    path: string;
    name: string;
    mime: string;
    size: number;
};

type PresignRequestFile = {
    purpose: 'media' | 'cover' | 'music';
    name: string;
    mime: string;
    size: number;
};

type PresignResponseItem = UploadedMediaMeta & {
    purpose: 'media' | 'cover' | 'music';
    index: number;
    upload_url: string;
    headers: Record<string, string>;
};

export type DirectUploadResult = {
    remote_media: UploadedMediaMeta[] | null;
    remote_cover: UploadedMediaMeta | null;
    remote_music: UploadedMediaMeta | null;
};

const mimeByExtension: Record<string, string> = {
    jpg: 'image/jpeg',
    jpeg: 'image/jpeg',
    png: 'image/png',
    webp: 'image/webp',
    mp4: 'video/mp4',
    mp3: 'audio/mpeg',
    wav: 'audio/wav',
};

function resolveMime(file: File): string {
    if (file.type && file.type !== 'application/octet-stream') {
        return file.type;
    }

    const ext = file.name.match(/\.([^.]+)$/)?.[1].toLowerCase() ?? '';

    return mimeByExtension[ext] ?? 'application/octet-stream';
}

const convertibleToJpeg = new Set(['image/png', 'image/webp']);

export async function convertImageToJpegIfNeeded(file: File): Promise<File> {
    if (!convertibleToJpeg.has(resolveMime(file))) {
        return file;
    }

    const url = URL.createObjectURL(file);
    try {
        const image = await new Promise<HTMLImageElement>((resolve, reject) => {
            const img = new Image();
            img.onload = () => resolve(img);
            img.onerror = () =>
                reject(new Error(`Gagal membaca gambar ${file.name}.`));
            img.src = url;
        });

        const canvas = document.createElement('canvas');
        canvas.width = image.naturalWidth;
        canvas.height = image.naturalHeight;

        const ctx = canvas.getContext('2d');
        if (!ctx) {
            throw new Error(`Gagal mengonversi gambar ${file.name} ke JPEG.`);
        }

        ctx.fillStyle = '#FFFFFF';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(image, 0, 0);

        const blob = await new Promise<Blob>((resolve, reject) => {
            canvas.toBlob(
                (result) => {
                    if (result) {
                        resolve(result);
                    } else {
                        reject(
                            new Error(
                                `Gagal mengonversi gambar ${file.name} ke JPEG.`,
                            ),
                        );
                    }
                },
                'image/jpeg',
                0.92,
            );
        });

        const baseName = file.name.replace(/\.[^.]+$/, '') || 'image';

        return new File([blob], `${baseName}.jpg`, {
            type: 'image/jpeg',
            lastModified: file.lastModified,
        });
    } finally {
        URL.revokeObjectURL(url);
    }
}

function xsrfToken(): string | undefined {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : undefined;
}

function putFileToPresignedUrl(
    file: File,
    target: PresignResponseItem,
    onProgress: (loadedBytes: number) => void,
): Promise<void> {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('PUT', target.upload_url);

        for (const [key, value] of Object.entries(target.headers)) {
            xhr.setRequestHeader(key, value);
        }

        xhr.upload.onprogress = (event) => {
            if (event.lengthComputable) {
                onProgress(event.loaded);
            }
        };

        xhr.onload = () => {
            if (xhr.status >= 200 && xhr.status < 300) {
                onProgress(file.size);
                resolve();
            } else {
                reject(
                    new Error(
                        `Upload failed (${xhr.status}) for ${file.name}.`,
                    ),
                );
            }
        };

        xhr.onerror = () => {
            reject(
                new Error(
                    `Network error while uploading ${file.name}. Check storage CORS settings.`,
                ),
            );
        };

        xhr.send(file);
    });
}

export async function uploadDraftFilesDirectly({
    presignUrl,
    format,
    media,
    cover,
    music,
    onProgress,
}: {
    presignUrl: string;
    format: ContentFormat;
    media: readonly File[];
    cover: File | null;
    music: File | null;
    onProgress?: (percentage: number) => void;
}): Promise<DirectUploadResult> {
    const entries: { file: File; meta: PresignRequestFile }[] = [];

    for (const file of media) {
        entries.push({
            file,
            meta: {
                purpose: 'media',
                name: file.name,
                mime: resolveMime(file),
                size: file.size,
            },
        });
    }

    if (cover) {
        entries.push({
            file: cover,
            meta: {
                purpose: 'cover',
                name: cover.name,
                mime: resolveMime(cover),
                size: cover.size,
            },
        });
    }

    if (music) {
        entries.push({
            file: music,
            meta: {
                purpose: 'music',
                name: music.name,
                mime: resolveMime(music),
                size: music.size,
            },
        });
    }

    if (entries.length === 0) {
        return { remote_media: null, remote_cover: null, remote_music: null };
    }

    const token = xsrfToken();
    const response = await fetch(presignUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(token ? { 'X-XSRF-TOKEN': token } : {}),
        },
        body: JSON.stringify({
            format,
            files: entries.map(({ meta }) => meta),
        }),
    });

    if (!response.ok) {
        const body = (await response.json().catch(() => null)) as {
            message?: string;
            errors?: Record<string, string[]>;
        } | null;
        const firstError = body?.errors
            ? Object.values(body.errors)[0]?.[0]
            : undefined;
        throw new Error(
            firstError || body?.message || 'Unable to prepare media upload.',
        );
    }

    const { uploads } = (await response.json()) as {
        uploads: PresignResponseItem[];
    };

    const totalBytes = entries.reduce((sum, { file }) => sum + file.size, 0);
    const loadedByIndex = Array.from({ length: entries.length }, () => 0);

    const reportProgress = () => {
        if (!onProgress || totalBytes <= 0) return;
        const loaded = loadedByIndex.reduce((sum, bytes) => sum + bytes, 0);
        onProgress(Math.min(100, Math.round((loaded / totalBytes) * 100)));
    };

    await Promise.all(
        uploads.map((target) => {
            const entry = entries[target.index];
            return putFileToPresignedUrl(entry.file, target, (loaded) => {
                loadedByIndex[target.index] = loaded;
                reportProgress();
            });
        }),
    );

    const remoteMedia: UploadedMediaMeta[] = [];
    let remoteCover: UploadedMediaMeta | null = null;
    let remoteMusic: UploadedMediaMeta | null = null;

    for (const target of uploads) {
        const meta: UploadedMediaMeta = {
            path: target.path,
            name: target.name,
            mime: target.mime,
            size: target.size,
        };

        if (target.purpose === 'media') {
            remoteMedia.push(meta);
        } else if (target.purpose === 'cover') {
            remoteCover = meta;
        } else {
            remoteMusic = meta;
        }
    }

    return {
        remote_media: remoteMedia.length > 0 ? remoteMedia : null,
        remote_cover: remoteCover,
        remote_music: remoteMusic,
    };
}
