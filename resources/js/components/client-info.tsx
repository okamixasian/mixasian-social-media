import { useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { update } from '@/routes/clients';

export function ClientInfo({
    client,
    canManage,
}: {
    client: {
        id: number;
        name: string;
        is_active: boolean;
        report_timezone?: string | null;
    };
    canManage: boolean;
}) {
    const form = useForm({
        name: client.name,
        is_active: client.is_active,
        report_timezone: client.report_timezone ?? '',
    });

    return (
        <section
            id="client-info"
            aria-labelledby="client-info-heading"
            className="scroll-mt-4 rounded-lg border bg-card p-4 sm:p-5"
        >
            <h2 id="client-info-heading" className="text-lg font-semibold">
                Info Klien
            </h2>
            {canManage ? (
                <form
                    className="mt-4 grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.put(update.url(client.id), {
                            preserveScroll: true,
                        });
                    }}
                >
                    <div className="grid gap-4 sm:grid-cols-[minmax(0,1fr)_minmax(10rem,14rem)]">
                        <div className="grid content-start gap-2">
                            <Label htmlFor="client-name">Nama Klien</Label>
                            <Input
                                id="client-name"
                                name="name"
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData(
                                        'name',
                                        event.currentTarget.value,
                                    )
                                }
                                required
                                maxLength={120}
                                aria-invalid={Boolean(form.errors.name)}
                                disabled={form.processing}
                            />
                            <InputError message={form.errors.name} />
                        </div>
                        <div className="grid content-start gap-2">
                            <Label htmlFor="client-status">Status Klien</Label>
                            <Select
                                value={form.data.is_active ? '1' : '0'}
                                onValueChange={(value) =>
                                    form.setData('is_active', value === '1')
                                }
                                disabled={form.processing}
                            >
                                <SelectTrigger
                                    id="client-status"
                                    className="w-full"
                                    aria-invalid={Boolean(
                                        form.errors.is_active,
                                    )}
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="1">Active</SelectItem>
                                    <SelectItem value="0">Inactive</SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.is_active} />
                        </div>
                    </div>
                    <div className="grid content-start gap-2 sm:max-w-xs">
                        <Label htmlFor="client-report-timezone">
                            Zona Waktu Laporan
                        </Label>
                        <Select
                            value={form.data.report_timezone || '__none__'}
                            onValueChange={(value) =>
                                form.setData(
                                    'report_timezone',
                                    value === '__none__' ? '' : value,
                                )
                            }
                            disabled={form.processing}
                        >
                            <SelectTrigger
                                id="client-report-timezone"
                                className="w-full"
                                aria-invalid={Boolean(
                                    form.errors.report_timezone,
                                )}
                            >
                                <SelectValue placeholder="Pilih zona waktu" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="__none__">
                                    Belum ditetapkan
                                </SelectItem>
                                <SelectItem value="Asia/Jakarta">
                                    WIB (Asia/Jakarta)
                                </SelectItem>
                                <SelectItem value="Asia/Makassar">
                                    WITA (Asia/Makassar)
                                </SelectItem>
                                <SelectItem value="Asia/Jayapura">
                                    WIT (Asia/Jayapura)
                                </SelectItem>
                                <SelectItem value="Asia/Singapore">
                                    SGT (Asia/Singapore)
                                </SelectItem>
                                <SelectItem value="UTC">UTC</SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.report_timezone} />
                    </div>
                    <Button
                        type="submit"
                        className="justify-self-start"
                        disabled={form.processing || !form.isDirty}
                    >
                        Simpan Perubahan
                    </Button>
                </form>
            ) : (
                <dl className="mt-4 grid gap-4 text-sm sm:grid-cols-[minmax(0,1fr)_minmax(10rem,14rem)]">
                    <div className="min-w-0">
                        <dt className="text-muted-foreground">Nama Klien</dt>
                        <dd className="wrap-anywhere">{client.name}</dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Status Klien</dt>
                        <dd>{client.is_active ? 'Active' : 'Inactive'}</dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">
                            Zona Waktu Laporan
                        </dt>
                        <dd>{client.report_timezone ?? 'Belum ditetapkan'}</dd>
                    </div>
                </dl>
            )}
        </section>
    );
}
