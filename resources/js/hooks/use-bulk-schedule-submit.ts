import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { scheduleReturnQuery } from '@/components/client-schedule-navigation';
import { batchPayload, batchTransfer } from '@/lib/bulk-schedule';
import { mapBatchErrors } from '@/lib/bulk-schedule-errors';
import type {
    BulkDraft,
    DraftMetadata,
    DraftSnapshot,
    BatchErrors,
    BatchRow,
} from '@/lib/bulk-schedule';
import {
    releaseBatchUploads,
    uploadDraftFilesDirectly,
} from '@/lib/direct-upload';
import type { UploadedMediaMeta } from '@/lib/direct-upload';
import {
    store,
    presign,
    release,
    saveDraft,
} from '@/routes/clients/bulk-schedule';

import type { ClientScheduleContext } from '@/types/client-content';

type Options = {
    clientId: number;
    directMediaUpload: boolean;
    context?: ClientScheduleContext;
    destination: string | null;
    rows: BatchRow[];
    batchReady: boolean;
    snapshot: DraftSnapshot;
    onSaved: (draft: BulkDraft) => void;
    onMessage: (message: string) => void;
    onValidationError: (errors: BatchErrors, message: string) => void;
};

export function useBulkScheduleSubmit({
    clientId,
    directMediaUpload,
    context,
    destination,
    rows,
    batchReady,
    snapshot,
    onSaved,
    onMessage,
    onValidationError,
}: Options) {
    const inFlight = useRef(false);
    const [busy, setBusy] = useState(false);
    const [progress, setProgress] = useState(0);
    const submitUrl = store.url(clientId, {
        query: scheduleReturnQuery(context),
    });
    const draftUrl = saveDraft.url(clientId, {
        query: scheduleReturnQuery(context),
    });
    const [saving, setSaving] = useState(false);
    const canSubmit = batchReady && !busy;

    function finish() {
        inFlight.current = false;
        setBusy(false);
        setSaving(false);
    }

    async function submit(metadata?: DraftMetadata) {
        if ((!metadata && !canSubmit) || inFlight.current) return;
        inFlight.current = true;
        setBusy(true);
        setSaving(!!metadata);
        setProgress(0);
        onMessage('');
        const payload = batchPayload(rows);
        const { items, uploads } = payload;
        const direct = directMediaUpload && !metadata && !snapshot.version;
        const remote: UploadedMediaMeta[] = [];
        const reserved: string[] = [];
        async function cleanup() {
            try {
                await releaseBatchUploads(release.url(clientId), reserved);
            } catch (error) {
                onMessage(
                    error instanceof Error
                        ? error.message
                        : 'Gagal membersihkan unggahan sementara.',
                );
            }
        }
        try {
            if (direct) {
                for (const [index, item] of items.entries()) {
                    const { format } = rows[index].content;
                    const positions = [
                        ...new Set(item.media.filter((key) => !remote[key])),
                    ];
                    const media = positions.map((key) => uploads[key]);
                    const cover =
                        item.cover !== null && !remote[item.cover]
                            ? uploads[item.cover]
                            : null;
                    const music =
                        item.music !== null && !remote[item.music]
                            ? uploads[item.music]
                            : null;
                    const uploaded = await uploadDraftFilesDirectly({
                        onReserved: (paths) => reserved.push(...paths),
                        presignUrl: presign.url(clientId),
                        format,
                        media,
                        cover,
                        music,
                        onProgress: (percent) =>
                            setProgress(
                                Math.floor(
                                    ((index + percent / 100) * 95) /
                                        items.length,
                                ),
                            ),
                    });
                    uploaded.remote_media?.forEach((file, position) => {
                        remote[positions[position]] = file;
                    });
                    if (uploaded.remote_cover && item.cover !== null)
                        remote[item.cover] = uploaded.remote_cover;
                    if (uploaded.remote_music && item.music !== null)
                        remote[item.music] = uploaded.remote_music;
                }
            }
            router.post(
                metadata ? draftUrl : submitUrl,
                direct
                    ? { items, uploads: remote, destination }
                    : {
                          ...batchTransfer(payload, snapshot, metadata),
                          destination,
                      },
                {
                    preserveScroll: metadata ? true : 'errors',
                    onSuccess: (page) => {
                        if (metadata && page.props.bulkDraft)
                            onSaved(page.props.bulkDraft as BulkDraft);
                    },
                    forceFormData: !direct,
                    onProgress: (event) => setProgress(event?.percentage ?? 0),
                    onError: async (errors) => {
                        const { byId, message } = mapBatchErrors(
                            rows,
                            errors,
                            !!metadata,
                        );
                        onValidationError(byId, message);
                        if (reserved.length) await cleanup();
                    },
                    onHttpException: (response) => {
                        onMessage(
                            response.status === 413
                                ? 'Ukuran unggahan melebihi batas server.'
                                : metadata
                                  ? 'Periksa draf di Konten sebelum mencoba lagi.'
                                  : 'Periksa kalender sebelum mengirim ulang.',
                        );
                        return false;
                    },
                    onNetworkError: () => {
                        onMessage(
                            metadata
                                ? 'Koneksi terputus. Periksa draf di Konten.'
                                : 'Koneksi terputus. Periksa kalender sebelum mengirim ulang.',
                        );
                        return false;
                    },
                    onFinish: finish,
                },
            );
        } catch (error) {
            await cleanup();
            finish();
            onMessage(
                error instanceof Error
                    ? error.message
                    : 'Gagal mengunggah media.',
            );
        }
    }
    return { submit, submitUrl, draftUrl, saving, canSubmit, busy, progress };
}
