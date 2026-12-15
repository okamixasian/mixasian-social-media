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
    return (
        <Badge
            variant="outline"
            title={label ? status.replaceAll('_', ' ') : undefined}
            className={cn(
                'max-w-full capitalize',
                statusColors[status],
                className,
            )}
        >
            {label ?? status.replaceAll('_', ' ')}
        </Badge>
    );
}
