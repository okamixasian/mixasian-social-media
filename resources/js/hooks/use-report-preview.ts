import { useCallback, useEffect, useRef, useState } from 'react';

type PreviewSession = {
    preview_id: string;
    render_id: string;
    page_count: number;
    expires_at: string;
};

function readCsrfToken(): string {
    const meta = document.querySelector<HTMLMetaElement>(
        'meta[name="csrf-token"]',
    );
    return meta?.content ?? '';
}

export function useReportPreview(
    clientId: number,
    reportId: number,
    versionId: number,
) {
    const [session, setSession] = useState<PreviewSession | null>(null);
    const [completed, setCompleted] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const abortRef = useRef<AbortController | null>(null);

    const baseUrl = `/clients/${clientId}/reports/${reportId}/versions/${versionId}`;

    useEffect(() => {
        return () => {
            abortRef.current?.abort();
        };
    }, [baseUrl]);

    const initiate = useCallback(async (): Promise<PreviewSession | null> => {
        abortRef.current?.abort();
        const controller = new AbortController();
        abortRef.current = controller;

        setBusy(true);
        setError(null);
        setCompleted(false);

        try {
            const response = await fetch(`${baseUrl}/preview`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': readCsrfToken(),
                },
                signal: controller.signal,
            });

            if (!response.ok) {
                const payload = (await response.json().catch(() => null)) as {
                    message?: string;
                } | null;
                setError(
                    payload?.message ?? 'Preview tidak dapat dimulai saat ini.',
                );
                return null;
            }

            const data = (await response.json()) as PreviewSession;
            setSession(data);
            return data;
        } catch (err) {
            if (err instanceof DOMException && err.name === 'AbortError') {
                return null;
            }
            setError('Koneksi terputus saat memulai preview.');
            return null;
        } finally {
            setBusy(false);
        }
    }, [baseUrl]);

    const confirmComplete = useCallback(
        async (preview: PreviewSession, pages: number[]): Promise<boolean> => {
            try {
                const response = await fetch(
                    `${baseUrl}/preview/${preview.preview_id}/complete`,
                    {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': readCsrfToken(),
                        },
                        body: JSON.stringify({
                            render_id: preview.render_id,
                            pages,
                        }),
                    },
                );

                if (!response.ok) {
                    const payload = (await response
                        .json()
                        .catch(() => null)) as { message?: string } | null;
                    setError(
                        payload?.message ??
                            'Konfirmasi kelengkapan halaman ditolak.',
                    );
                    return false;
                }

                setCompleted(true);
                return true;
            } catch {
                setError('Gagal mengonfirmasi kelengkapan halaman.');
                return false;
            }
        },
        [baseUrl],
    );

    const download = useCallback(
        async (format: 'pdf' | 'docx'): Promise<boolean> => {
            if (!session || !completed) {
                setError('Tampilkan seluruh halaman preview terlebih dahulu.');
                return false;
            }

            setBusy(true);
            setError(null);

            try {
                const response = await fetch(`${baseUrl}/download`, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json, application/pdf, application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': readCsrfToken(),
                    },
                    body: JSON.stringify({
                        preview_id: session.preview_id,
                        render_id: session.render_id,
                        format,
                    }),
                });

                if (!response.ok) {
                    const payload = (await response
                        .json()
                        .catch(() => null)) as { message?: string } | null;
                    setError(
                        payload?.message ??
                            `Unduhan ${format.toUpperCase()} gagal.`,
                    );
                    return false;
                }

                const blob = await response.blob();
                const disposition = response.headers.get('Content-Disposition');
                const match = disposition?.match(/filename="([^"]+)"/);
                const filename = match?.[1] ?? `report.${format}`;

                const objectUrl = URL.createObjectURL(blob);
                const anchor = document.createElement('a');
                anchor.href = objectUrl;
                anchor.download = filename;
                document.body.appendChild(anchor);
                anchor.click();
                anchor.remove();
                URL.revokeObjectURL(objectUrl);

                return true;
            } catch {
                setError(
                    `Koneksi terputus saat mengunduh ${format.toUpperCase()}.`,
                );
                return false;
            } finally {
                setBusy(false);
            }
        },
        [baseUrl, completed, session],
    );

    const inlineUrl = session
        ? `${baseUrl}/preview/${session.preview_id}`
        : null;

    return {
        session,
        completed,
        busy,
        error,
        inlineUrl,
        initiate,
        confirmComplete,
        download,
    };
}
