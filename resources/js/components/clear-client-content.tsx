import { useHttp } from '@inertiajs/react';
import { Trash2, TriangleAlert } from 'lucide-react';
import { useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { clear, clearPreview } from '@/routes/clients/content';

type Summary = {
    name: string;
    count: number;
    legacy: number;
    scheduled: number;
    busy: boolean;
    blocked: string | null;
    remoteCount: number;
    version: string;
};
type Result = { deleted: number; cancelled: number; failedFiles: number };

export function ClearClientContent({ clientId }: { clientId: number }) {
    const [open, setOpen] = useState(false);
    const [summary, setSummary] = useState<Summary | null>(null);
    const [result, setResult] = useState<Result | null>(null);
    const [failure, setFailure] = useState(false);
    const preview = useHttp();
    const form = useHttp({
        confirmation: '',
        version: '',
        count: 0,
        scheduled: 0,
    });
    const clearing = useRef(false);
    const [completed, setCompleted] = useState(0);
    const allowed =
        summary && summary.count > 0 && !summary.busy && !summary.blocked;
    const error =
        form.errors.version ??
        form.errors.confirmation ??
        Object.values(form.errors)[0];

    async function loadSummary() {
        setCompleted(0);
        setResult(null);
        setSummary(null);
        setFailure(false);
        form.clearErrors();
        try {
            const data = (await preview.submit(
                clearPreview(clientId),
            )) as Summary;
            setSummary(data);
            form.setData({
                confirmation: '',
                version: data.version,
                count: data.count,
                scheduled: data.scheduled,
            });
        } catch {
            setFailure(true);
        }
    }

    async function remove() {
        if (
            clearing.current ||
            !allowed ||
            form.processing ||
            form.data.confirmation !== summary.name
        )
            return;
        clearing.current = true;
        try {
            let current = summary;
            for (;;) {
                form.transform(() => ({
                    confirmation: summary.name,
                    version: current.version,
                    count: current.count,
                    scheduled: current.scheduled,
                }));
                const data = (await form.submit(clear(clientId))) as
                    | Result
                    | { next: Summary }
                    | undefined;
                if (!data) {
                    setFailure(true);
                    return;
                }
                if (!('next' in data)) {
                    if (data.deleted !== summary.count) {
                        setFailure(true);
                        return;
                    }
                    setResult({ ...data, cancelled: summary.scheduled });
                    setOpen(false);
                    return;
                }
                if (
                    data.next.remoteCount !== current.remoteCount - 1 ||
                    data.next.name !== summary.name ||
                    data.next.count !== summary.count
                ) {
                    setFailure(true);
                    return;
                }
                current = data.next;
                setCompleted(summary.remoteCount - current.remoteCount);
            }
        } catch {
            setFailure(true);
        } finally {
            clearing.current = false;
        }
    }

    return (
        <section
            aria-labelledby="danger-zone"
            className="rounded-lg border border-destructive/40 bg-card p-3 min-[821px]:p-5"
        >
            <h2
                className="flex items-center gap-2 text-[17px] font-semibold min-[821px]:text-xl"
                id="danger-zone"
            >
                <TriangleAlert className="size-5 text-destructive" /> Danger
                Zone
            </h2>
            <div className="mt-3 flex flex-wrap items-center justify-between gap-3">
                <p className="max-w-xl text-sm text-muted-foreground">
                    Hapus konten individual dan postingan lama untuk klien ini.
                    Akun klien, koneksi Meta, dan Upload Activity tetap
                    tersimpan.
                </p>
                <Dialog
                    open={open}
                    onOpenChange={(next) => {
                        if (
                            clearing.current ||
                            form.processing ||
                            preview.processing
                        )
                            return;
                        setOpen(next);
                        if (next) void loadSummary();
                    }}
                >
                    <DialogTrigger asChild>
                        <Button type="button" variant="destructive">
                            <Trash2 /> Clear All Content
                        </Button>
                    </DialogTrigger>
                    <DialogContent className="max-h-[90dvh] overflow-y-auto">
                        <DialogHeader className="text-left">
                            <DialogTitle>Clear All Content</DialogTitle>
                            <DialogDescription className="wrap-anywhere">
                                {summary ? (
                                    <>
                                        <strong className="text-foreground">
                                            {summary.name}
                                        </strong>{' '}
                                        memiliki {summary.count} konten.
                                        {summary.legacy > 0 &&
                                            ' Termasuk ' +
                                                summary.legacy +
                                                ' publikasi foto lama.'}
                                        {summary.scheduled > 0 &&
                                            ' ' +
                                                summary.scheduled +
                                                ' jadwal publikasi akan dibatalkan.'}
                                    </>
                                ) : failure ? (
                                    'Gagal memuat data. Buka kembali dialog ini.'
                                ) : (
                                    'Memuat jumlah konten…'
                                )}
                            </DialogDescription>
                        </DialogHeader>
                        <form
                            className="grid gap-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                void remove();
                            }}
                        >
                            {summary?.blocked && !summary.busy && (
                                <InputError
                                    role="alert"
                                    message={summary.blocked}
                                />
                            )}
                            {completed > 0 && (
                                <p role="status" className="text-sm">
                                    Jadwal Facebook dibatalkan: {completed}.{' '}
                                    {failure &&
                                        'Periksa jumlah terbaru sebelum melanjutkan.'}
                                </p>
                            )}
                            {summary?.busy && (
                                <p role="alert" className="text-sm">
                                    Publikasi sedang diproses. Tunggu hingga
                                    selesai lalu coba lagi.
                                </p>
                            )}
                            {allowed && (
                                <>
                                    <div className="grid gap-2 text-sm leading-relaxed">
                                        <p>
                                            Penghapusan ini permanen. Draft,
                                            jadwal konten individual, file
                                            media, riwayat publikasi, dan
                                            insight terkait akan dihapus dari
                                            Mixasian. Draf massal tetap
                                            disimpan.
                                        </p>
                                        {summary.remoteCount > 1 && (
                                            <p>
                                                Jadwal Facebook akan dibatalkan
                                                satu per satu. Jika suatu
                                                langkah gagal, pembatalan yang
                                                sudah terkonfirmasi tetap
                                                berlaku dan seluruh konten lokal
                                                disimpan sampai langkah
                                                terakhir.
                                            </p>
                                        )}
                                        <p>
                                            Postingan yang sudah tayang tetap
                                            tersedia dan dikelola langsung di
                                            Instagram atau Facebook.
                                        </p>
                                    </div>
                                    <div className="grid gap-2">
                                        <Label
                                            className="block leading-relaxed wrap-anywhere"
                                            htmlFor="clear-confirmation"
                                        >
                                            Ketik{' '}
                                            <strong>{summary.name}</strong>{' '}
                                            untuk mengonfirmasi.
                                        </Label>
                                        <Input
                                            id="clear-confirmation"
                                            autoComplete="off"
                                            placeholder="Nama klien"
                                            disabled={
                                                form.processing || failure
                                            }
                                            value={form.data.confirmation}
                                            onChange={(e) =>
                                                form.setData(
                                                    'confirmation',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            role="alert"
                                            message={
                                                error ??
                                                (failure
                                                    ? 'Hasil penghapusan belum dapat dipastikan. Buka kembali dialog untuk memeriksa data terbaru.'
                                                    : undefined)
                                            }
                                        />
                                    </div>
                                </>
                            )}
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={
                                        form.processing || preview.processing
                                    }
                                    onClick={() => setOpen(false)}
                                >
                                    Batal
                                </Button>
                                {allowed && (
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={
                                            failure ||
                                            form.processing ||
                                            form.data.confirmation !==
                                                summary.name
                                        }
                                    >
                                        {form.processing
                                            ? 'Menghapus…'
                                            : 'Hapus ' +
                                              summary.count +
                                              ' konten'}
                                    </Button>
                                )}
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
            {result && (
                <div
                    role="status"
                    className="mt-4 rounded-md bg-muted p-3 text-sm"
                >
                    {result.deleted} konten dihapus. {result.cancelled} jadwal
                    dibatalkan.
                    {result.failedFiles > 0 && (
                        <p className="mt-1 font-medium text-amber-800 dark:text-amber-200">
                            {result.failedFiles} file belum dapat dibersihkan.
                            Minta administrator memeriksa log penyimpanan
                            Mixasian.
                        </p>
                    )}
                </div>
            )}
        </section>
    );
}
