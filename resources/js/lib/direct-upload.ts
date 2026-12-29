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
const convertibleImages = new Set(['image/jpeg', 'image/png', 'image/webp']);

const INSTAGRAM_FEED_MIN_RATIO = 0.8; // 4:5
const INSTAGRAM_FEED_MAX_RATIO = 1.91; // 1.91:1
const STORY_ASPECT_RATIO = 9 / 16; // 9:16

export type ImageFitMode = 'instagram-feed' | 'story';

export function instagramFeedCanvasSize(
    width: number,
    height: number,
): { width: number; height: number; adjusted: boolean } {
    if (width <= 0 || height <= 0) {
        return { width, height, adjusted: false };
    }

    const ratio = width / height;

    if (ratio > INSTAGRAM_FEED_MAX_RATIO) {
        return {
            width,
            height: Math.ceil(width / INSTAGRAM_FEED_MAX_RATIO),
            adjusted: true,
        };
    }

    if (ratio < INSTAGRAM_FEED_MIN_RATIO) {
        return {
            width: Math.ceil(height * INSTAGRAM_FEED_MIN_RATIO),
            height,
            adjusted: true,
        };
    }

    return { width, height, adjusted: false };
}

export function storyCanvasSize(
    width: number,
    height: number,
): { width: number; height: number; adjusted: boolean } {
    if (width <= 0 || height <= 0) {
        return { width, height, adjusted: false };
    }

    const ratio = width / height;
    if (Math.abs(ratio - STORY_ASPECT_RATIO) < 0.01) {
        return { width, height, adjusted: false };
    }

    if (ratio > STORY_ASPECT_RATIO) {
        return {
            width,
            height: Math.round(width / STORY_ASPECT_RATIO),
            adjusted: true,
        };
    }

    return {
        width: Math.round(height * STORY_ASPECT_RATIO),
        height,
        adjusted: true,
    };
}

export async function convertImageToJpegIfNeeded(
    file: File,
    options?: {
        fitInstagramFeed?: boolean;
        fitMode?: ImageFitMode;
        convertToJpeg?: boolean;
    },
): Promise<File> {
    const mime = resolveMime(file);
    const convertToJpeg = options?.convertToJpeg ?? true;
    const needsJpeg = convertToJpeg && convertibleToJpeg.has(mime);
    const fitMode: ImageFitMode | undefined =
        options?.fitMode ??
        (options?.fitInstagramFeed ? 'instagram-feed' : undefined);
    const checkRatio = Boolean(fitMode) && convertibleImages.has(mime);

    if (!needsJpeg && !checkRatio) {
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

        const naturalWidth = image.naturalWidth;
        const naturalHeight = image.naturalHeight;
        const target =
            fitMode === 'story'
                ? storyCanvasSize(naturalWidth, naturalHeight)
                : fitMode === 'instagram-feed'
                  ? instagramFeedCanvasSize(naturalWidth, naturalHeight)
                  : {
                        width: naturalWidth,
                        height: naturalHeight,
                        adjusted: false,
                    };

        if (!needsJpeg && !target.adjusted) {
            return file;
        }

        const canvas = document.createElement('canvas');
        canvas.width = target.width;
        canvas.height = target.height;

        const ctx = canvas.getContext('2d');
        if (!ctx) {
            throw new Error(`Gagal mengonversi gambar ${file.name} ke JPEG.`);
        }

        ctx.fillStyle = fitMode === 'story' ? '#000000' : '#FFFFFF';
        ctx.fillRect(0, 0, canvas.width, canvas.height);

        const offsetX = Math.round((target.width - naturalWidth) / 2);
        const offsetY = Math.round((target.height - naturalHeight) / 2);
        ctx.drawImage(image, offsetX, offsetY, naturalWidth, naturalHeight);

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
    onReserved,
}: {
    presignUrl: string;
    format: ContentFormat;
    media: readonly File[];
    cover: File | null;
    music: File | null;
    onReserved?: (paths: string[]) => void;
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

    onReserved?.(uploads.map((target) => target.path));
    const results = await Promise.allSettled(
        uploads.map((target) => {
            const entry = entries[target.index];
            return putFileToPresignedUrl(entry.file, target, (loaded) => {
                loadedByIndex[target.index] = loaded;
                reportProgress();
            });
        }),
    );

    const failed = results.find((result) => result.status === 'rejected');
    if (failed) throw failed.reason;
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

export async function releaseBatchUploads(url: string, paths: string[]) {
    if (!paths.length) return;
    const token = xsrfToken();
    const response = await fetch(url, {
        method: 'DELETE',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            ...(token ? { 'X-XSRF-TOKEN': token } : {}),
        },
        body: JSON.stringify({ paths }),
    });
    if (!response.ok) throw new Error('Gagal membersihkan unggahan sementara.');
}
