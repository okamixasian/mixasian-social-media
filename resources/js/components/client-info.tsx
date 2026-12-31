import { useForm } from '@inertiajs/react';
import { Check, ChevronsUpDown, Search } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import { update } from '@/routes/clients';

const COMMON_TIMEZONES = [
    { value: 'Asia/Jakarta', label: 'WIB (Asia/Jakarta)' },
    { value: 'Asia/Makassar', label: 'WITA (Asia/Makassar)' },
    { value: 'Asia/Jayapura', label: 'WIT (Asia/Jayapura)' },
    { value: 'Asia/Singapore', label: 'SGT (Asia/Singapore)' },
    { value: 'UTC', label: 'UTC' },
] as const;

const COMMON_TIMEZONE_VALUES = new Set<string>(
    COMMON_TIMEZONES.map((zone) => zone.value),
);

export function ClientInfo({
    client,
    canManage,
    reportTimezones,
}: {
    client: {
        id: number;
        name: string;
        is_active: boolean;
        report_timezone?: string | null;
    };
    canManage: boolean;
    reportTimezones?: string[] | null;
}) {
    const [timezoneOpen, setTimezoneOpen] = useState(false);
    const [timezoneSearch, setTimezoneSearch] = useState('');

    const form = useForm({
        name: client.name,
        is_active: client.is_active,
        report_timezone: client.report_timezone || 'Asia/Makassar',
    });

    const query = timezoneSearch.trim().toLowerCase();
    const filteredCommonTimezones = COMMON_TIMEZONES.filter(
        (zone) =>
            query === '' ||
            zone.label.toLowerCase().includes(query) ||
            zone.value.toLowerCase().includes(query),
    );
    const filteredOtherTimezones = (reportTimezones ?? []).filter(
        (zone) =>
            !COMMON_TIMEZONE_VALUES.has(zone) &&
            (query === '' || zone.toLowerCase().includes(query)),
    );
    const selectedTimezoneLabel =
        COMMON_TIMEZONES.find(
            (zone) => zone.value === form.data.report_timezone,
        )?.label ??
        form.data.report_timezone ??
        'WITA (Asia/Makassar)';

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
                        <DropdownMenu
                            open={timezoneOpen}
                            onOpenChange={(open) => {
                                setTimezoneOpen(open);
                                if (!open) {
                                    setTimezoneSearch('');
                                }
                            }}
                        >
                            <DropdownMenuTrigger asChild>
                                <Button
                                    id="client-report-timezone"
                                    type="button"
                                    variant="outline"
                                    role="combobox"
                                    aria-expanded={timezoneOpen}
                                    aria-invalid={Boolean(
                                        form.errors.report_timezone,
                                    )}
                                    disabled={form.processing}
                                    className="w-full justify-between font-normal"
                                >
                                    <span className="truncate">
                                        {selectedTimezoneLabel}
                                    </span>
                                    <ChevronsUpDown className="ml-2 size-4 shrink-0 opacity-50" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="start"
                                className="w-(--radix-dropdown-menu-trigger-width) min-w-64 p-0"
                            >
                                <div className="border-b p-2">
                                    <div className="relative">
                                        <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                                        <Input
                                            value={timezoneSearch}
                                            onChange={(event) =>
                                                setTimezoneSearch(
                                                    event.currentTarget.value,
                                                )
                                            }
                                            onKeyDown={(event) => {
                                                if (
                                                    event.key !== 'Escape' &&
                                                    event.key !== 'Tab'
                                                ) {
                                                    event.stopPropagation();
                                                }
                                            }}
                                            placeholder="Cari zona waktu..."
                                            aria-label="Cari zona waktu"
                                            className="h-8 pl-8"
                                            autoFocus
                                        />
                                    </div>
                                </div>
                                <div className="max-h-64 overflow-y-auto p-1">
                                    {filteredCommonTimezones.length === 0 &&
                                    filteredOtherTimezones.length === 0 ? (
                                        <p className="px-2 py-4 text-center text-sm text-muted-foreground">
                                            Zona waktu tidak ditemukan.
                                        </p>
                                    ) : (
                                        <>
                                            {filteredCommonTimezones.length >
                                                0 && (
                                                <DropdownMenuGroup>
                                                    <DropdownMenuLabel className="text-xs font-medium text-muted-foreground">
                                                        Umum
                                                    </DropdownMenuLabel>
                                                    {filteredCommonTimezones.map(
                                                        (zone) => (
                                                            <DropdownMenuItem
                                                                key={zone.value}
                                                                onSelect={() => {
                                                                    form.setData(
                                                                        'report_timezone',
                                                                        zone.value,
                                                                    );
                                                                    setTimezoneOpen(
                                                                        false,
                                                                    );
                                                                }}
                                                                className="justify-between"
                                                            >
                                                                <span className="truncate">
                                                                    {zone.label}
                                                                </span>
                                                                <Check
                                                                    className={cn(
                                                                        'size-4 shrink-0',
                                                                        form
                                                                            .data
                                                                            .report_timezone ===
                                                                            zone.value
                                                                            ? 'opacity-100'
                                                                            : 'opacity-0',
                                                                    )}
                                                                />
                                                            </DropdownMenuItem>
                                                        ),
                                                    )}
                                                </DropdownMenuGroup>
                                            )}
                                            {filteredOtherTimezones.length >
                                                0 && (
                                                <DropdownMenuGroup>
                                                    <DropdownMenuLabel className="text-xs font-medium text-muted-foreground">
                                                        Semua Zona Waktu
                                                    </DropdownMenuLabel>
                                                    {filteredOtherTimezones.map(
                                                        (zone) => (
                                                            <DropdownMenuItem
                                                                key={zone}
                                                                onSelect={() => {
                                                                    form.setData(
                                                                        'report_timezone',
                                                                        zone,
                                                                    );
                                                                    setTimezoneOpen(
                                                                        false,
                                                                    );
                                                                }}
                                                                className="justify-between"
                                                            >
                                                                <span className="truncate">
                                                                    {zone}
                                                                </span>
                                                                <Check
                                                                    className={cn(
                                                                        'size-4 shrink-0',
                                                                        form
                                                                            .data
                                                                            .report_timezone ===
                                                                            zone
                                                                            ? 'opacity-100'
                                                                            : 'opacity-0',
                                                                    )}
                                                                />
                                                            </DropdownMenuItem>
                                                        ),
                                                    )}
                                                </DropdownMenuGroup>
                                            )}
                                        </>
                                    )}
                                </div>
                            </DropdownMenuContent>
                        </DropdownMenu>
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
                        <dd>{client.report_timezone || 'Asia/Makassar'}</dd>
                    </div>
                </dl>
            )}
        </section>
    );
}
