import { Link } from '@inertiajs/react';
import { ClientContentStatusBadge } from '@/components/client-content-status-badge';
import { Button } from '@/components/ui/button';
import { contentLabel } from '@/lib/content-label';
import { formats, platforms } from '@/types/client-content';
import type { ScheduleItem } from '@/types/schedule';

export function ScheduleCard({ item }: { item: ScheduleItem }) {
    const label = contentLabel(item);
    const destinations = platforms.filter(({ key }) =>
        item.platforms.includes(key),
    );

    return (
        <Button
            asChild
            variant="outline"
            className="grid h-auto w-full min-w-0 justify-items-start gap-1.5 px-3 py-2.5 text-left whitespace-normal shadow-none @min-[740px]:px-2"
        >
            <Link href={item.detailsUrl}>
                <time
                    dateTime={item.scheduledAt}
                    className="font-semibold text-primary tabular-nums"
                >
                    {item.time}{' '}
                    <span className="ml-1 text-[10px] font-medium">WITA</span>
                </time>
                <div className="grid w-full min-w-0 gap-1">
                    <span
                        title={label}
                        className="line-clamp-3 text-sm leading-snug font-semibold wrap-anywhere"
                    >
                        {label}
                    </span>
                    <span
                        title={item.clientName}
                        className="text-xs leading-snug wrap-anywhere text-muted-foreground @min-[740px]:line-clamp-2"
                    >
                        {item.clientName}
                    </span>
                </div>
                <div className="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs leading-tight text-muted-foreground">
                    {destinations.map(({ key, label }) => (
                        <span key={key}>{label}</span>
                    ))}
                    <span className="font-medium">
                        {formats[item.format].label}
                    </span>
                </div>
                <ClientContentStatusBadge
                    status={item.status}
                    className="px-1.5 text-[10px] leading-tight wrap-anywhere whitespace-normal"
                />
            </Link>
        </Button>
    );
}
