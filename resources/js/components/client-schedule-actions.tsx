import { Link, useHttp } from '@inertiajs/react';
import {
    CalendarPlus,
    Copy,
    Ellipsis,
    Link2,
    Link2Off,
    Plus,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { scheduleReturnQuery } from '@/components/client-schedule-navigation';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { useClipboard } from '@/hooks/use-clipboard';
import { create as bulkSchedule } from '@/routes/clients/bulk-schedule';
import {
    destroy,
    index,
    store,
} from '@/actions/App/Http/Controllers/ClientScheduleShareController';
import type { ClientScheduleContext } from '@/types/client-content';

export function ClientScheduleActions({
    clientId,
    clientName,
    context,
    canShare,
    onAdd,
}: {
    clientId: number;
    clientName: string;
    context: ClientScheduleContext;
    canShare: boolean;
    onAdd?: () => void;
}) {
    const [open, setOpen] = useState(false);
    const [url, setUrl] = useState<string | null>();
    const [error, setError] = useState('');
    const request = useHttp<Record<string, never>, { url: string | null }>();
    const [, copy] = useClipboard();

    if (!onAdd && !canShare) return null;

    async function updateLink(
        action: typeof index | typeof store | typeof destroy,
    ) {
        setError('');
        try {
            const result = await request.submit(action(clientId));
            setUrl(result.url);
            if (action === destroy) toast.success('Tautan dicabut.');
        } catch {
            setError('Gagal memperbarui tautan. Coba lagi.');
        }
    }

    async function copyLink(link: string) {
        if (await copy(link)) {
            setError('');
            toast.success('Tautan disalin.');
        } else {
            setError('Pilih tautan di atas dan salin secara manual.');
        }
    }

    return (
        <>
            <DropdownMenu modal={false}>
                <DropdownMenuTrigger asChild>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        className="size-11 min-[821px]:size-9"
                        aria-label="Tindakan jadwal"
                    >
                        <Ellipsis aria-hidden="true" className="size-5" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align="end"
                    collisionPadding={12}
                    className="max-h-[var(--radix-dropdown-menu-content-available-height)] w-48 max-w-[calc(100vw-1.5rem)] overflow-y-auto [&_[role=menuitem]]:min-h-11 min-[821px]:[&_[role=menuitem]]:min-h-9"
                >
                    {onAdd && (
                        <>
                            <DropdownMenuItem asChild>
                                <Link
                                    href={bulkSchedule(clientId, {
                                        query: scheduleReturnQuery(context),
                                    })}
                                >
                                    <CalendarPlus aria-hidden="true" /> Jadwal
                                    massal
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem onSelect={onAdd}>
                                <Plus aria-hidden="true" /> Tambah jadwal
                            </DropdownMenuItem>
                        </>
                    )}
                    {canShare && (
                        <DropdownMenuItem
                            onSelect={() => {
                                setUrl(undefined);
                                setOpen(true);
                                void updateLink(index);
                            }}
                        >
                            <Link2 aria-hidden="true" /> Bagikan jadwal
                        </DropdownMenuItem>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>
            {canShare && (
                <Dialog
                    open={open}
                    onOpenChange={(next) => {
                        if (!request.processing) setOpen(next);
                    }}
                >
                    <DialogContent className="min-w-0 grid-cols-[minmax(0,1fr)]">
                        <DialogHeader>
                            <DialogTitle>Bagikan jadwal</DialogTitle>
                            <DialogDescription className="wrap-anywhere">
                                Siapa pun yang memiliki tautan ini dapat melihat
                                jadwal, caption, dan media{' '}
                                <strong>{clientName}</strong> sampai tautan
                                dicabut. Draf tetap privat.
                            </DialogDescription>
                        </DialogHeader>
                        {url && (
                            <Input
                                readOnly
                                aria-label="Tautan jadwal"
                                value={url}
                                onFocus={(event) =>
                                    event.currentTarget.select()
                                }
                            />
                        )}
                        {request.processing && (
                            <p
                                role="status"
                                className="text-sm text-muted-foreground"
                            >
                                {url === undefined
                                    ? 'Memuat tautan…'
                                    : 'Memperbarui tautan…'}
                            </p>
                        )}
                        {error && <InputError message={error} />}
                        <DialogFooter>
                            {url === undefined ? (
                                error && (
                                    <Button
                                        onClick={() => void updateLink(index)}
                                    >
                                        Coba lagi
                                    </Button>
                                )
                            ) : url ? (
                                <>
                                    <Button
                                        variant="destructive"
                                        disabled={request.processing}
                                        onClick={() => void updateLink(destroy)}
                                    >
                                        <Link2Off aria-hidden="true" /> Cabut
                                        tautan
                                    </Button>
                                    <Button
                                        disabled={request.processing}
                                        onClick={() => void copyLink(url)}
                                    >
                                        <Copy aria-hidden="true" /> Salin tautan
                                    </Button>
                                </>
                            ) : (
                                <Button
                                    disabled={request.processing}
                                    onClick={() => void updateLink(store)}
                                >
                                    <Link2 aria-hidden="true" /> Buat tautan
                                </Button>
                            )}
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}
