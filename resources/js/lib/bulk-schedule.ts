import type { DraftForm } from '@/hooks/use-content-editor';
import type { ClientPlatform } from '@/types/client-content';

export const mb = 1024 * 1024;
export const uploadLimit = 48 * mb;
export type BatchDateRange = { start: string; end: string };
export type Defaults = {
    range: BatchDateRange;
    time: string;
    platforms: ClientPlatform[];
};
export type BatchRow = {
    id: number;
    content: DraftForm;
    manualSlot: boolean;
    manualPlatforms: boolean;
};
export type Limits = {
    items: number;
    files: number;
    fileBytes: number;
    bodyBytes: number;
};

export function newRow(
    id: number,
    platforms: ClientPlatform[],
    file?: File,
): BatchRow {
    return {
        id,
        manualSlot: false,
        manualPlatforms: false,
        content: {
            title: file?.name.replace(/\.[^.]+$/, '').slice(0, 120) ?? '',
            format: file && /\.mp4$/i.test(file.name) ? 'reels' : 'feed',
            platforms,
            caption: '',
            link_label: '',
            slot: null,
            media: file ? [file] : [],
            cover: null,
            music: null,
            remove_media_indexes: [],
            remove_cover: false,
            remove_music: false,
        },
    };
}

export type UploadFormat = 'auto' | DraftForm['format'];
export const batchPeriodDays = 30;

export function initialBatchRange(today: string): BatchDateRange {
    const end = new Date(today + 'T00:00:00Z');
    end.setUTCDate(end.getUTCDate() + 6);
    return { start: today, end: end.toISOString().slice(0, 10) };
}

export function batchRangeError({ start, end }: BatchDateRange) {
    if (!start || !end) return 'Pilih kedua tanggal.';
    if (end < start)
        return 'Tanggal akhir harus sama atau setelah tanggal awal.';
    const span = Date.parse(end) - Date.parse(start);
    if (span >= batchPeriodDays * 86_400_000)
        return 'Rentang maksimal ' + batchPeriodDays + ' hari.';
    return undefined;
}

export function availableSlots(
    range: BatchDateRange,
    time: string,
    occupied: Set<string>,
    now: string,
): string[] {
    if (batchRangeError(range) || !/^([01]\d|2[0-3]):[0-5]\d$/.test(time))
        return [];
    // Advance calendar dates independently of the browser's time zone.
    const cursor = new Date(range.start + 'T00:00:00Z');
    const slots: string[] = [];
    for (let index = 0; index < batchPeriodDays; index++) {
        const date = cursor.toISOString().slice(0, 10);
        if (date > range.end) break;
        const slot = date + ' ' + time;
        if (slot > now && !occupied.has(slot)) slots.push(slot);
        cursor.setUTCDate(cursor.getUTCDate() + 1);
    }
    return slots;
}

// Only assign the supplied rows. Existing rows keep their slots, even after a deletion.
export function assignSlots(
    rows: BatchRow[],
    slots: string[],
    existing: BatchRow[] = [],
): BatchRow[] {
    const reserved = new Set<string>();
    let lastAutomaticDate = '';
    for (const row of existing) {
        const slot = row.content.slot;
        if (!slot) continue;
        reserved.add(slot);
        if (!row.manualSlot && slot.slice(0, 10) > lastAutomaticDate)
            lastAutomaticDate = slot.slice(0, 10);
    }
    for (const row of rows) {
        if (row.manualSlot && row.content.slot) reserved.add(row.content.slot);
    }

    const available = slots.filter(
        (slot) => slot.slice(0, 10) > lastAutomaticDate && !reserved.has(slot),
    );
    let index = 0;
    return rows.map((row) => {
        if (row.manualSlot) return row;
        const slot = available[index++] ?? null;
        return { ...row, content: { ...row.content, slot } };
    });
}

export function applyRowChanges(
    rows: BatchRow[],
    row: BatchRow,
    content: DraftForm,
): BatchRow[] {
    const updated = {
        ...row,
        content,
        manualSlot: row.manualSlot || content.slot !== row.content.slot,
        manualPlatforms:
            row.manualPlatforms ||
            content.platforms.join() !== row.content.platforms.join(),
    };
    return rows.some((item) => item.id === row.id)
        ? rows.map((item) => (item.id === row.id ? updated : item))
        : [...rows, updated];
}

export type BatchErrors = Record<number, Record<string, string>>;

export type BulkDraftSummary = {
    range: BatchDateRange;
    time: string | null;
    count: number;
    savedAt: string;
};

type Payload = ReturnType<typeof batchPayload>;
export type BulkDraft = {
    version: string;
    defaults: Defaults;
    uploadFormat: UploadFormat;
    items: (Payload['items'][number] &
        Pick<BatchRow, 'manualSlot' | 'manualPlatforms'>)[];
    files: {
        id: string;
        name: string;
        url: string;
        mime: string;
        size: number;
    }[];
};

export type DraftSnapshot = {
    version: string | null;
    files: File[];
    keys: Map<File, string>;
    metadata: string;
};

export function draftMetadata(
    rows: BatchRow[],
    payload: Payload,
    defaults: Defaults,
    uploadFormat: UploadFormat,
) {
    return {
        defaults,
        upload_format: uploadFormat,
        items: payload.items.map((item, i) => ({
            ...item,
            manualSlot: rows[i].manualSlot,
            manualPlatforms: rows[i].manualPlatforms,
        })),
    };
}

export type DraftMetadata = ReturnType<typeof draftMetadata>;

export function draftSnapshot(
    draft: BulkDraft | null,
    uploads: File[],
    metadata: DraftMetadata,
    sourceFiles: (File | null)[] = uploads,
): DraftSnapshot {
    const keys = new Map<File, string>();
    draft?.files.forEach((asset, i) => {
        const file = sourceFiles[i];
        if (file) keys.set(file, asset.id);
    });
    return {
        version: draft?.version ?? null,
        files: uploads,
        keys,
        metadata: JSON.stringify(metadata),
    };
}

export function draftChanged(
    snapshot: DraftSnapshot,
    metadata: DraftMetadata,
    uploads: File[],
) {
    return (
        JSON.stringify(metadata) !== snapshot.metadata ||
        uploads.length !== snapshot.files.length ||
        uploads.some((file, i) => file !== snapshot.files[i])
    );
}

// File indices refer to the complete list. Only 'new' entries consume multipart uploads.
export function batchTransfer(
    payload: Payload,
    snapshot: DraftSnapshot,
    metadata?: DraftMetadata,
) {
    if (!metadata && !snapshot.version) return payload;
    const references = payload.uploads.map(
        (file) => snapshot.keys.get(file) ?? 'new',
    );
    return {
        batch: JSON.stringify({
            ...(metadata ?? { items: payload.items }),
            draft_version: snapshot.version,
            references,
        }),
        uploads: payload.uploads.filter((_, i) => references[i] === 'new'),
    };
}

export function restoreDraft(draft: BulkDraft, loaded: (File | null)[]) {
    const rows = restoreRows(draft, loaded);
    const errors: BatchErrors = {};
    const payload = batchPayload(rows);
    const metadata = draftMetadata(
        rows,
        payload,
        draft.defaults,
        draft.uploadFormat,
    );
    // Keep the server's original indices even when a missing file leaves a gap.
    draft.items.forEach((item, index) => {
        const fields = {
            media: item.media,
            cover: [item.cover],
            music: [item.music],
        };
        for (const [field, refs] of Object.entries(fields)) {
            if (refs.some((key) => key != null && !loaded[key])) {
                (errors[rows[index].id] ??= {})[field] =
                    'File ' +
                    field +
                    ' tidak tersedia. Ganti sebelum menjadwalkan.';
            }
        }
    });
    const snapshot = draftSnapshot(draft, payload.uploads, metadata, loaded);
    return { rows, errors, snapshot };
}

function restoreRows(draft: BulkDraft, files: (File | null)[]): BatchRow[] {
    return draft.items.map((item, i) => {
        const row = newRow(i + 1, item.platforms);
        return {
            ...row,
            manualSlot: item.manualSlot,
            manualPlatforms: item.manualPlatforms,
            content: {
                ...row.content,
                title: item.title ?? '',
                caption: item.caption ?? '',
                link_label: item.link_label ?? '',
                format: item.format,
                slot: item.slot ?? null,
                media: item.media
                    .map((index) => files[index])
                    .filter((file) => file !== null),
                cover: item.cover == null ? null : files[item.cover],
                music: item.music == null ? null : files[item.music],
            },
        };
    });
}

export type ReviewIssue = {
    kind: 'conflict' | 'schedule' | 'content';
    message: string;
};

const slotConflict: ReviewIssue = {
    kind: 'conflict',
    message: 'This time slot is already booked. Choose another one.',
};

export function primaryIssue(
    local: ReviewIssue[],
    server?: Record<string, string>,
): ReviewIssue | undefined {
    if (server?.slot === slotConflict.message) return slotConflict;
    if (local.length) return local[0];

    const first = Object.entries(server ?? {})[0];
    if (!first) return undefined;
    const [field, message] = first;
    return { kind: field === 'slot' ? 'schedule' : 'content', message };
}

export function issues(
    row: BatchRow,
    rows: BatchRow[],
    occupied: Set<string>,
    now: string,
    hasTime = true,
) {
    const { media, title, slot, platforms, cover, music, format } = row.content;
    const errors: ReviewIssue[] = [];
    function scheduleError(message: string) {
        errors.push({ kind: 'schedule', message });
    }
    function contentError(message: string) {
        errors.push({ kind: 'content', message });
    }

    if (!slot) {
        scheduleError(
            hasTime
                ? 'Jam otomatis tidak tersedia. Perpanjang rentang atau pilih jam manual.'
                : 'Tentukan jam tayang untuk konten ini.',
        );
    } else {
        if (
            occupied.has(slot) ||
            rows.some(
                (other) => other.id !== row.id && other.content.slot === slot,
            )
        )
            errors.push(slotConflict);
        else if (slot <= now) scheduleError('Pilih waktu yang akan datang.');
    }
    if (!title.trim()) contentError('Masukkan judul.');
    if (!platforms.length) contentError('Pilih akun.');
    if (!media.length) contentError('Tambahkan media.');
    const files = [
        ...media,
        ...(cover ? [cover] : []),
        ...(music ? [music] : []),
    ];
    const photos = media.filter((file) => !isVideo(file));
    // The publisher prepares photo Stories with music as MP4.
    const publishedPhotos = music && format === 'story' ? [] : photos;
    const covers = cover ? [cover] : [];
    if (
        media.some(
            (file) =>
                !/\.(jpe?g|png|webp|mp4)$/i.test(file.name) ||
                (format === 'feed' && isVideo(file)) ||
                (format === 'reels' && !isVideo(file)),
        )
    )
        contentError('Periksa format media.');
    if (
        platforms.includes('instagram') &&
        [...publishedPhotos, ...covers].some(
            (file) => !/\.jpe?g$/i.test(file.name),
        )
    )
        contentError('Foto dan sampul Instagram harus JPEG.');
    if (
        platforms.includes('facebook') &&
        publishedPhotos.some((file) => /\.webp$/i.test(file.name))
    )
        contentError('Foto Facebook harus JPEG atau PNG.');
    if (
        [...photos, ...covers].some((file) => file.size > 8 * mb) ||
        (music && music.size > 8 * mb)
    )
        contentError('Ukuran setiap gambar dan musik maksimal 8 MB.');
    if (files.reduce((total, file) => total + file.size, 0) > uploadLimit)
        contentError('Konten ini melebihi 48 MB.');
    return errors;
}

export function isVideo(file: File) {
    return /\.mp4$/i.test(file.name);
}

// One multipart upload per File, even if a Story was duplicated.
export function batchPayload(rows: BatchRow[]) {
    const uploads: File[] = [];
    function reference(file: File) {
        const found = uploads.indexOf(file);
        return found >= 0 ? found : uploads.push(file) - 1;
    }
    const items = rows.map(({ content }) => {
        const {
            title,
            caption,
            link_label,
            format,
            platforms,
            slot,
            media,
            cover,
            music,
        } = content;
        return {
            title,
            caption,
            link_label,
            format,
            platforms,
            slot,
            media: media.map(reference),
            cover: cover ? reference(cover) : null,
            music: music ? reference(music) : null,
        };
    });
    return { items, uploads };
}

export function uploadProblem(
    payload: ReturnType<typeof batchPayload>,
    limits: Limits,
    retained?: ReadonlyMap<File, string>,
) {
    const { uploads, items } = payload;
    if (uploads.length > limits.files || items.length > limits.items)
        return (
            'Batas sekali kirim adalah ' +
            limits.items +
            ' konten dan ' +
            limits.files +
            ' file.'
        );
    if (
        limits.fileBytes &&
        uploads.some((file) => file.size > limits.fileBytes)
    )
        return 'Ukuran file melebihi batas server.';
    for (const [index, item] of items.entries()) {
        const bytes = [...item.media, item.music, item.cover].reduce<number>(
            (total, key) => total + (key == null ? 0 : uploads[key].size),
            0,
        );
        if (bytes > uploadLimit)
            return 'Konten ' + (index + 1) + ' melebihi 48 MB.';
    }
    const metadata = new Blob([JSON.stringify(items)]).size;
    const size = uploads.reduce(
        (bytes, file) => bytes + (retained?.has(file) ? 0 : file.size),
        metadata,
    );
    // Leave space for multipart headers, nested input names and filenames.
    if (limits.bodyBytes && size + 256 * 1024 > limits.bodyBytes)
        return 'Ukuran unggahan terlalu besar. Bagi konten dalam beberapa pengiriman.';
    return '';
}
