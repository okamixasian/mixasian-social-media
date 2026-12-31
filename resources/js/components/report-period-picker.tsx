import { useForm } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import { useState } from 'react';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { ReportClientOption } from '@/types/report';

function generateUuid(): string {
    if (
        typeof crypto !== 'undefined' &&
        typeof crypto.randomUUID === 'function'
    ) {
        return crypto.randomUUID();
    }
    return '00000000-0000-4000-8000-000000000000';
}

export function ReportPeriodPicker({
    clients,
    defaultClientId,
}: {
    clients: ReportClientOption[];
    defaultClientId?: number | null;
}) {
    const [open, setOpen] = useState(false);
    const initialClientId = defaultClientId ?? clients[0]?.id ?? 0;

    const form = useForm({
        client_id: initialClientId,
        start_date: '',
        end_date: '',
        request_id: generateUuid(),
    });

    const selectedClient = clients.find((c) => c.id === form.data.client_id);
    const disabledReason = !selectedClient
        ? 'Pilih klien terlebih dahulu.'
        : !selectedClient.is_active
          ? 'Klien sedang tidak aktif.'
          : !selectedClient.report_timezone
            ? 'Zona waktu laporan klien belum ditetapkan oleh Superadmin.'
            : !selectedClient.meta_connected
              ? 'Koneksi Meta klien belum siap atau perlu dihubungkan ulang.'
              : !form.data.start_date || !form.data.end_date
                ? 'Pilih tanggal mulai dan tanggal akhir.'
                : form.data.start_date > form.data.end_date
                  ? 'Tanggal mulai tidak boleh melewati tanggal akhir.'
                  : null;

    function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!selectedClient || disabledReason !== null) {
            return;
        }

        form.post(`/clients/${selectedClient.id}/reports`, {
            onSuccess: () => {
                setOpen(false);
                form.setData('request_id', generateUuid());
            },
        });
    }

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                if (next) {
                    form.clearErrors();
                    form.setData('request_id', generateUuid());
                }
            }}
        >
            <DialogTrigger asChild>
                <Button type="button">
                    <CalendarDays />
                    Generate Report
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Generate Report</DialogTitle>
                    <DialogDescription>
                        Laporan mencakup seluruh publikasi yang dapat dibaca
                        dari Facebook Page dan Instagram Professional dalam
                        rentang tanggal pilihan, termasuk unggahan dari luar
                        Mixasian.
                    </DialogDescription>
                </DialogHeader>
                <form className="grid gap-4" onSubmit={handleSubmit}>
                    <div className="grid gap-2">
                        <Label htmlFor="report-client-select">Client</Label>
                        {clients.length === 1 && selectedClient ? (
                            <p className="text-sm font-medium">
                                {selectedClient.name}
                            </p>
                        ) : (
                            <Select
                                value={
                                    form.data.client_id > 0
                                        ? String(form.data.client_id)
                                        : ''
                                }
                                onValueChange={(value) =>
                                    form.setData('client_id', Number(value))
                                }
                            >
                                <SelectTrigger id="report-client-select">
                                    <SelectValue placeholder="Choose client" />
                                </SelectTrigger>
                                <SelectContent>
                                    {clients.map((client) => (
                                        <SelectItem
                                            key={client.id}
                                            value={String(client.id)}
                                        >
                                            {client.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        )}
                        {selectedClient?.report_timezone && (
                            <p className="text-xs text-muted-foreground">
                                Timezone: {selectedClient.report_timezone}
                            </p>
                        )}
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="report-start-date">
                                Tanggal Mulai
                            </Label>
                            <Input
                                id="report-start-date"
                                type="date"
                                value={form.data.start_date}
                                onChange={(event) =>
                                    form.setData(
                                        'start_date',
                                        event.currentTarget.value,
                                    )
                                }
                                required
                            />
                            <InputError message={form.errors.start_date} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="report-end-date">
                                Tanggal Akhir
                            </Label>
                            <Input
                                id="report-end-date"
                                type="date"
                                value={form.data.end_date}
                                onChange={(event) =>
                                    form.setData(
                                        'end_date',
                                        event.currentTarget.value,
                                    )
                                }
                                required
                            />
                            <InputError message={form.errors.end_date} />
                        </div>
                    </div>

                    <InputError message={form.errors.request_id} />

                    {disabledReason && (
                        <p className="text-xs text-muted-foreground">
                            {disabledReason}
                        </p>
                    )}

                    <DialogFooter>
                        <Button
                            type="submit"
                            disabled={
                                form.processing || disabledReason !== null
                            }
                        >
                            {form.processing
                                ? 'Memproses...'
                                : 'Generate Report'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
