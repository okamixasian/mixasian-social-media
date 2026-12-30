import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

const statusColors: Record<string, string> = {
    published:
        'border-emerald-600/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    scheduled: 'border-sky-600/30 bg-sky-500/10 text-sky-700 dark:text-sky-300',
    publishing: 'border-primary/30 bg-primary/10 text-primary',
    failed: 'border-destructive/30 bg-destructive/10 text-destructive',
    partially_published:
        'border-amber-600/30 bg-amber-500/10 text-amber-800 dark:text-amber-300',
    needs_review:
        'border-amber-600/30 bg-amber-500/10 text-amber-800 dark:text-amber-300',
    waiting_for_confirmation:
        'border-amber-600/30 bg-amber-500/10 text-amber-800 dark:text-amber-300',
};

const statusLabels: Record<string, string> = {
    draft: 'Draft',
    scheduled: 'Terjadwal',
    publishing: 'Sedang dipublikasikan',
    published: 'Terbit',
    partially_published: 'Sebagian terbit',
    needs_review: 'Perlu ditinjau',
    failed: 'Gagal',
    pending: 'Menunggu',
    processing: 'Diproses',
    waiting: 'Menunggu giliran',
    waiting_for_confirmation: 'Menunggu konfirmasi',
    sending: 'Mengirim',
    review: 'Perlu ditinjau',
};

export function ClientContentStatusBadge({
    status,
    label,
    className,
}: {
    status: string;
    label?: string;
    className?: string;
}) {
    const resolvedLabel =
        label ?? statusLabels[status] ?? status.replaceAll('_', ' ');

    return (
        <Badge
            variant="outline"
            title={resolvedLabel}
            className={cn('max-w-full', statusColors[status], className)}
        >
            {resolvedLabel}
        </Badge>
    );
}
