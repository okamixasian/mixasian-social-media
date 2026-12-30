import { Link, router, useHttp } from '@inertiajs/react';
import { CalendarDays, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import type { BulkDraftSummary } from '@/lib/bulk-schedule';
import { formatWitaDateTime } from '@/lib/client-content-time';
import { create, destroyDraft } from '@/routes/clients/bulk-schedule';

const day = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Makassar',
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

export function BulkDraftCard({
    clientId,
    draft,
    canDelete = false,
}: {
    clientId: number;
    draft: BulkDraftSummary;
    canDelete?: boolean;
}) {
    const { range, time, count, savedAt } = draft;
    return (
        <Card className="flex-row flex-wrap items-center justify-between gap-4 p-4 shadow-none">
            <div className="grid min-w-0 gap-1.5">
                <div className="flex flex-wrap items-center gap-2">
                    <h3 className="font-semibold">Draf jadwal massal</h3>
                    <Badge variant="secondary">{count} konten</Badge>
                </div>
                <p className="flex flex-wrap items-center gap-2 text-sm">
                    <CalendarDays className="size-4" aria-hidden="true" />
                    {day.formatRange(
                        new Date(range.start),
                        new Date(range.end),
                    )}
                    {time && ' · ' + time + ' WITA'}
                </p>
                <p className="text-xs text-muted-foreground">
                    Terakhir disimpan {formatWitaDateTime(savedAt)}
                </p>
            </div>
            <div className="flex flex-wrap gap-2">
                <Button asChild size="sm">
                    <Link href={create(clientId, { query: { draft: 1 } })}>
                        Lanjutkan draf
                    </Link>
                </Button>
                {canDelete && (
                    <DeleteBulkDraft
                        clientId={clientId}
                        version={draft.version}
                        onDeleted={() =>
                            router.reload({ only: ['bulkDraftSummary'] })
                        }
                    />
                )}
            </div>
        </Card>
    );
}

export function DeleteBulkDraft({
    clientId,
    version,
    disabled,
    onDeleted,
}: {
    clientId: number;
    version: string;
    disabled?: boolean;
    onDeleted: () => void;
}) {
    const [open, setOpen] = useState(false);
    const [failure, setFailure] = useState(false);
    const inFlight = useRef(false);
    const form = useHttp<{ draft_version: string }, { deleted: boolean }>({
        draft_version: version,
    });

    function changeOpen(next: boolean) {
        if (inFlight.current) return;
        if (next) {
            // Polling dapat menyegarkan kartu saat dialog konfirmasi terbuka.
            form.setData('draft_version', version);
            form.clearErrors();
            setFailure(false);
        }
        setOpen(next);
    }

    async function remove() {
        if (!open || disabled || inFlight.current) return;
        inFlight.current = true;
        setFailure(false);
        try {
            const result = await form.submit(destroyDraft(clientId));
            if (!result?.deleted) {
                setFailure(true);
                return;
            }
        } catch {
            setFailure(true);
            return;
        } finally {
            inFlight.current = false;
        }
        setOpen(false);
        toast.success('Draf jadwal massal dihapus.');
        onDeleted();
    }

    return (
        <Dialog open={open} onOpenChange={changeOpen}>
            <DialogTrigger asChild>
                <Button
                    type="button"
                    size="sm"
                    variant="destructive"
                    disabled={disabled || form.processing}
                >
                    <Trash2 aria-hidden="true" /> Hapus Draf
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Hapus draf jadwal massal?</DialogTitle>
                    <DialogDescription>
                        Ini akan menghapus draf jadwal massal beserta seluruh
                        item yang tersimpan di dalamnya. Tindakan ini tidak
                        dapat dibatalkan.
                    </DialogDescription>
                </DialogHeader>
                {failure && (
                    <InputError
                        role="alert"
                        message={
                            Object.values(form.errors)[0] ??
                            'Tidak dapat menghapus draf jadwal massal. Silakan coba lagi.'
                        }
                    />
                )}
                <DialogFooter>
                    <DialogClose asChild>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                        >
                            Batal
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        disabled={disabled || form.processing}
                        onClick={remove}
                    >
                        {form.processing && <Spinner aria-hidden="true" />}
                        Hapus Draf
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
