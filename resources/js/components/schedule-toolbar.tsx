import { Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { schedule } from '@/routes';
import { platforms } from '@/types/client-content';
import type { SchedulePageProps } from '@/types/schedule';

export function ScheduleToolbar({
    clients,
    filters,
    week,
}: Pick<SchedulePageProps, 'clients' | 'filters' | 'week'>) {
    const query = {
        client: filters.client ?? undefined,
        platform: filters.platform === 'all' ? undefined : filters.platform,
    };

    function applyFilter(next: { client?: string; platform?: string }) {
        router.get(
            schedule.url({ query: { ...query, week: week.start, ...next } }),
            {},
            { preserveScroll: true, replace: true },
        );
    }

    return (
        <div className="flex flex-wrap items-end justify-between gap-4 rounded-lg border bg-card p-3 sm:px-4">
            <nav
                aria-label="Navigasi minggu"
                className="flex flex-wrap items-center gap-1.5"
            >
                <Button asChild variant="outline" size="icon">
                    <Link
                        href={schedule({
                            query: { ...query, week: week.previous },
                        })}
                        aria-label="Minggu sebelumnya"
                    >
                        <ChevronLeft aria-hidden="true" />
                    </Link>
                </Button>
                <Button asChild variant="outline" size="icon">
                    <Link
                        href={schedule({
                            query: { ...query, week: week.next },
                        })}
                        aria-label="Minggu berikutnya"
                    >
                        <ChevronRight aria-hidden="true" />
                    </Link>
                </Button>
                <Button asChild variant="outline" className="ml-1">
                    <Link href={schedule({ query })}>Hari Ini</Link>
                </Button>
            </nav>

            <div className="grid w-full min-w-0 grid-cols-1 items-end gap-2 min-[440px]:grid-cols-2 sm:w-auto sm:grid-cols-[minmax(0,13rem)_minmax(0,11rem)]">
                <div className="grid min-w-0 gap-1.5">
                    <Label htmlFor="schedule-client">Klien</Label>
                    <Select
                        value={filters.client?.toString() ?? 'all'}
                        onValueChange={(client) =>
                            applyFilter({
                                client: client === 'all' ? undefined : client,
                            })
                        }
                    >
                        <SelectTrigger
                            id="schedule-client"
                            className="w-full min-w-0"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent
                            align="start"
                            className="max-w-[85vw] sm:max-w-96"
                        >
                            <SelectItem value="all">Semua klien</SelectItem>
                            {clients.map((client) => (
                                <SelectItem
                                    key={client.id}
                                    value={String(client.id)}
                                    className="wrap-anywhere whitespace-normal"
                                >
                                    {client.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <div className="grid min-w-0 gap-1.5">
                    <Label htmlFor="schedule-platform">Platform</Label>
                    <Select
                        value={filters.platform}
                        onValueChange={(platform) =>
                            applyFilter({
                                platform:
                                    platform === 'all' ? undefined : platform,
                            })
                        }
                    >
                        <SelectTrigger
                            id="schedule-platform"
                            className="w-full min-w-0"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent align="end">
                            <SelectItem value="all">Semua platform</SelectItem>
                            {platforms.map(({ key, label }) => (
                                <SelectItem key={key} value={key}>
                                    {label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            </div>
        </div>
    );
}
