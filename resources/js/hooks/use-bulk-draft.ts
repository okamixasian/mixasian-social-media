import { useState, useEffect, useRef } from 'react';
import {
    draftMetadata,
    draftSnapshot,
    draftChanged,
    batchPayload,
    initialBatchRange,
    restoreDraft,
} from '@/lib/bulk-schedule';
import type {
    BulkDraft,
    Defaults,
    BatchRow,
    BatchErrors,
    UploadFormat,
} from '@/lib/bulk-schedule';
export function useBulkDraft(bulkDraft: BulkDraft | null, today: string) {
    const [initialDraft] = useState(bulkDraft);
    const [loading, setLoading] = useState<'loading' | 'error' | null>(
        initialDraft ? 'loading' : null,
    );
    const [defaults, setDefaults] = useState<Defaults>(
        initialDraft?.defaults ?? {
            range: initialBatchRange(today),
            time: '',
            platforms: ['facebook', 'instagram'],
        },
    );
    const [rows, setRows] = useState<BatchRow[]>([]);
    const [uploadFormat, setUploadFormat] = useState<UploadFormat>(
        initialDraft?.uploadFormat ?? 'auto',
    );
    const [errors, setErrors] = useState<BatchErrors>({});
    const [message, setMessage] = useState('');

    const nextId = useRef(1);
    const payload = batchPayload(rows);
    const metadata = draftMetadata(rows, payload, defaults, uploadFormat);
    const [snapshot, setSnapshot] = useState(() =>
        draftSnapshot(null, [], metadata),
    );
    const dirty = draftChanged(snapshot, metadata, payload.uploads);

    useEffect(() => {
        if (!initialDraft) return;
        const controller = new AbortController();
        const { signal } = controller;
        const files = initialDraft.files.map(async (asset) => {
            const response = await fetch(asset.url, {
                signal,
                mode: 'same-origin',
                redirect: 'error',
            });
            // Only an authenticated, confirmed missing asset can be replaced in the editor.
            if (response.status === 410) return null;
            if (!response.ok) throw new Error('Draft media unavailable');
            const blob = await response.blob();
            if (blob.size !== asset.size)
                throw new Error('Incomplete draft media');
            return new File([blob], asset.name, { type: asset.mime });
        });
        void Promise.all(files)
            .then((loaded) => {
                if (signal.aborted) return;
                const restored = restoreDraft(initialDraft, loaded);
                nextId.current = restored.rows.length + 1;
                setRows(restored.rows);
                setSnapshot(restored.snapshot);
                setErrors(restored.errors);
                if (Object.keys(restored.errors).length) {
                    setMessage(
                        'Ada file draf yang hilang. Ganti file atau hapus baris terkait sebelum menyimpan.',
                    );
                }
                setLoading(null);
            })
            .catch(() => {
                if (!signal.aborted) setLoading('error');
                controller.abort();
            });
        return () => controller.abort();
    }, [initialDraft]);

    return {
        defaults,
        setDefaults,
        rows,
        setRows,
        uploadFormat,
        setUploadFormat,
        errors,
        setErrors,
        message,
        setMessage,
        nextId,
        payload,
        metadata,
        snapshot,
        onSaved: (draft: BulkDraft) =>
            setSnapshot(draftSnapshot(draft, payload.uploads, metadata)),
        hasMediaErrors: Object.values(errors).some((fields) =>
            Object.keys(fields).some((field) =>
                /^(media|music|cover)(\.|$)/.test(field),
            ),
        ),
        dirty,
        loading,
    };
}
