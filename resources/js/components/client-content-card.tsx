import { Facebook, Instagram } from 'lucide-react';
import { useId } from 'react';
import type { ReactNode } from 'react';
import { ClientContentMedia } from '@/components/client-content-preview';
import { ClientContentStatusBadge } from '@/components/client-content-status-badge';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { formatWitaDateTime } from '@/lib/client-content-time';
import { cn } from '@/lib/utils';
import type { ClientDraft, MetaSummary } from '@/types/client-content';
import { contentTargets, formats } from '@/types/client-content';

export function ClientContentCard({
    item,
    connection,
    variant = 'agenda',
    onPreview,
    previewLabel = 'View details for ' + item.title,
    header,
    actions,
}: {
    item: ClientDraft;
    connection: MetaSummary | null;
    variant?: 'content' | 'agenda' | 'calendar';
    onPreview: () => void;
    previewLabel?: string;
    header?: ReactNode;
    actions?: ReactNode;
}) {
    const titleId = useId();
    const isContent = variant === 'content';
    const isCalendar = variant === 'calendar';
    const targets = contentTargets(item, connection);
    const publishTime = item.proposedAtIso;
    const caption =
        item.caption || (item.format === 'story' ? item.link_label : null);

    return (
        <Card
            role="article"
            aria-labelledby={titleId}
            className={cn(
                'relative grid w-full min-w-0 grid-cols-[minmax(0,min(32%,8rem))_minmax(0,1fr)] items-start gap-3 rounded-lg p-3 shadow-none @min-[40rem]:grid-cols-[minmax(0,min(24%,12rem))_minmax(0,1fr)] @min-[40rem]:gap-5 @min-[40rem]:p-4',
                actions &&
                    (header
                        ? '@min-[40rem]:grid-rows-[auto_auto_1fr]'
                        : '@min-[40rem]:grid-rows-[auto_1fr]'),
                isCalendar &&
                    'grid-cols-[minmax(0,45%)_minmax(0,1fr)] @min-[40rem]:grid-cols-[minmax(0,min(42%,22.5rem))_minmax(0,1fr)]',
            )}
        >
            {header && (
                <div className="relative z-10 col-span-2 min-w-0 border-b pb-3">
                    {header}
                </div>
            )}
            <div
                className={cn('min-w-0', actions && '@min-[40rem]:row-span-2')}
            >
                <ClientContentMedia
                    format={item.format}
                    files={item.media}
                    cover={item.coverUrl}
                    layout="thumbnail"
                />
            </div>

            <div
                className={cn(
                    'grid min-w-0 content-start gap-3',
                    isCalendar && 'gap-2 @min-[40rem]:gap-3',
                )}
            >
                <div
                    className={cn(
                        'grid min-w-0 gap-1',
                        isCalendar && 'gap-2 @min-[40rem]:gap-3',
                    )}
                >
                    {targets.length === 0 ? (
                        <p className="text-xs text-muted-foreground">
                            No accounts selected
                        </p>
                    ) : isContent ? (
                        <p className="text-sm font-medium wrap-anywhere">
                            {targets
                                .map(({ label }) => label)
                                .reverse()
                                .join(' · ')}
                        </p>
                    ) : (
                        <ul
                            aria-label="Publishing accounts"
                            className="flex min-w-0 flex-wrap items-center gap-1.5"
                        >
                            {targets.map(({ key, label, name }) => {
                                const Icon =
                                    key === 'facebook' ? Facebook : Instagram;

                                return (
                                    <Badge
                                        asChild
                                        key={key}
                                        variant="outline"
                                        className="max-w-full min-w-0 whitespace-normal text-muted-foreground"
                                    >
                                        <li>
                                            <Icon
                                                className="shrink-0"
                                                aria-hidden="true"
                                            />
                                            <span className="min-w-0 wrap-anywhere">
                                                {name
                                                    ? label + ' · ' + name
                                                    : label}
                                            </span>
                                        </li>
                                    </Badge>
                                );
                            })}
                        </ul>
                    )}

                    <div className="flex min-w-0 items-baseline gap-1.5 text-xs text-muted-foreground">
                        <span className="shrink-0 font-medium">
                            {formats[item.format].label}
                        </span>
                        <span aria-hidden="true">·</span>
                        <ClientContentStatusBadge
                            status={item.status}
                            className={cn(
                                'min-w-0 leading-tight wrap-anywhere whitespace-normal',
                                isContent && 'border-0 bg-transparent p-0',
                                variant === 'agenda' && 'shrink',
                            )}
                        />
                    </div>

                    {publishTime && (
                        <p
                            className={cn(
                                'flex min-w-0 items-start gap-1.5 text-xs leading-4 font-medium text-muted-foreground tabular-nums',
                                !isContent && 'mb-2',
                            )}
                        >
                            <span className="min-w-0 wrap-anywhere">
                                Publish time:{' '}
                                <time dateTime={publishTime}>
                                    {formatWitaDateTime(publishTime)}
                                </time>
                            </span>
                        </p>
                    )}
                </div>

                <div className="grid min-w-0 gap-1">
                    <h3
                        id={titleId}
                        className="text-base leading-snug font-bold wrap-anywhere @min-[40rem]:text-lg"
                    >
                        {isContent && (
                            <span
                                aria-hidden="true"
                                className="text-sm font-medium text-muted-foreground"
                            >
                                Title:{' '}
                            </span>
                        )}
                        {item.title}
                    </h3>
                    {isContent && (
                        <span className="mt-2 text-[11px] font-semibold tracking-wide text-foreground uppercase">
                            Caption
                        </span>
                    )}
                    <p className="line-clamp-2 text-sm leading-5 wrap-anywhere whitespace-pre-wrap text-muted-foreground">
                        {caption || 'No caption'}
                    </p>
                </div>
            </div>

            <button
                type="button"
                className="absolute inset-0 cursor-pointer rounded-lg transition outline-none hover:bg-primary/5 hover:inset-ring hover:inset-ring-primary/40 focus-visible:inset-ring-2 focus-visible:inset-ring-ring"
                aria-haspopup="dialog"
                aria-label={previewLabel}
                onClick={onPreview}
            />

            {actions && (
                <div className="relative col-span-2 flex w-fit min-w-0 flex-wrap items-center gap-1.5 @min-[40rem]:col-span-1 @min-[40rem]:col-start-2 @min-[40rem]:self-end">
                    {actions}
                </div>
            )}
        </Card>
    );
}
