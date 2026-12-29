import type { DraftForm } from '@/hooks/use-content-editor';
import type { DraftFilePreview } from '@/components/client-draft-file-drop';
import type { ClientDraft } from '@/types/client-content';

export const uploadLimit = 48 * 1024 * 1024;

export function initialDraft(
    slot: string | null,
    draft?: ClientDraft,
): DraftForm {
    return {
        title: draft?.title ?? '',
        format: draft?.format ?? 'feed',
        platforms: draft?.platforms ?? ['facebook', 'instagram'],
        caption: draft?.caption ?? '',
        link_label: draft?.link_label ?? '',
        slot,
        media: [],
        cover: null,
        remove_media_indexes: [],
        remove_cover: false,
        music: null,
        remove_music: false,
    };
}

export function draftActionLabel(slot: string | null, draft?: ClientDraft) {
    if (draft?.status === 'scheduled') return 'Save changes';
    return slot ? 'Schedule publish' : 'Save as Draft';
}

// Inertia's keyed setter deep-clones the other fields, including File objects.
export function patchDraft(changes: Partial<DraftForm>) {
    return (current: DraftForm): DraftForm => ({ ...current, ...changes });
}

export function reorderFiles(
    files: readonly File[],
    from: number,
    to: number | null,
) {
    if (to === null || from === to || !files[from] || !files[to]) return null;

    const next = [...files];
    const [file] = next.splice(from, 1);
    next.splice(to, 0, file);
    return next;
}

export function syncDraftPreviews(
    previous: ReadonlyMap<File, DraftFilePreview>,
    files: readonly (File | null)[],
) {
    const next = new Map<File, DraftFilePreview>();
    for (const file of files) {
        if (!file || next.has(file)) continue;

        next.set(
            file,
            previous.get(file) ?? {
                file,
                name: file.name,
                url: URL.createObjectURL(file),
                video: file.type === 'video/mp4' || /\.mp4$/i.test(file.name),
            },
        );
    }

    for (const [file, preview] of previous) {
        if (!next.has(file)) URL.revokeObjectURL(preview.url);
    }
    return next;
}

export function targetIndex(
    list: HTMLElement | null,
    x: number,
    y: number,
): number | null {
    const tile = document
        .elementFromPoint(x, y)
        ?.closest<HTMLElement>('[data-file-index]');

    return tile && list?.contains(tile) ? Number(tile.dataset.fileIndex) : null;
}
