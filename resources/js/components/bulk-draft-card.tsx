import { Link } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import type { BulkDraftSummary } from '@/lib/bulk-schedule';
import { formatWitaDateTime } from '@/lib/client-content-time';
import { create } from '@/routes/clients/bulk-schedule';

const day = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Makassar',
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

export function BulkDraftCard({
    clientId,
    draft,
}: {
    clientId: number;
    draft: BulkDraftSummary;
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
            <Button asChild size="sm">
                <Link href={create(clientId, { query: { draft: 1 } })}>
                    Lanjutkan draf
                </Link>
            </Button>
        </Card>
    );
}
