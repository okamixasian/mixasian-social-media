import { useForm } from '@inertiajs/react';
import { useEffect, useState, useRef } from 'react';
import type { ClientPlatform, ContentFormat } from '@/types/client-content';
import type { DraftFilePreview } from '@/components/client-draft-file-drop';
import { syncDraftPreviews } from '@/lib/content-editor';
export type DraftForm = {
    title: string;
    format: ContentFormat;
    platforms: ClientPlatform[];
    caption: string;
    link_label: string;
    slot: string | null;
    media: File[];
    cover: File | null;
    remove_media_indexes: number[];
    remove_cover: boolean;
    music: File | null;
    remove_music: boolean;
};

type DraftUploads = Pick<
    DraftForm,
    'media' | 'cover' | 'remove_cover' | 'music' | 'remove_music'
>;

export function useContentEditor(initial: DraftForm) {
    const form = useForm<DraftForm>(initial);
    const { data } = form;
    const [sizeError, setSizeError] = useState('');
    const [inactiveUploads, setInactiveUploads] = useState<
        Partial<Record<ContentFormat, DraftUploads>>
    >({});
    const hasInactiveChanges = Object.values(inactiveUploads).some(
        ({ media, cover, remove_cover, music, remove_music }) =>
            media.length > 0 ||
            cover !== null ||
            remove_cover ||
            music !== null ||
            remove_music,
    );
    const uploadBytes = data.media.reduce(
        (sum, file) => sum + file.size,
        data.music?.size ?? 0,
    );
    return {
        form,
        uploadBytes,
        sizeError,
        setSizeError,
        inactiveUploads,
        setInactiveUploads,
        hasInactiveChanges,
    };
}

export function useDraftPreviews({ media, cover, music }: DraftUploads) {
    const [previews, setPreviews] = useState(
        () => new Map<File, DraftFilePreview>(),
    );
    const cache = useRef(previews);

    useEffect(() => {
        cache.current = syncDraftPreviews(cache.current, [
            ...media,
            cover,
            music,
        ]);
        setPreviews(cache.current);
    }, [media, cover, music]);

    useEffect(() => {
        return () => {
            cache.current = syncDraftPreviews(cache.current, []);
        };
    }, []);

    return previews;
}
