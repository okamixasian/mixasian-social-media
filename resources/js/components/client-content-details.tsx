import { Form, Link } from '@inertiajs/react';
import {
    CalendarDays,
    ChartNoAxesColumn,
    Facebook,
    Instagram,
    Music,
} from 'lucide-react';
import { ClientContentMedia } from '@/components/client-content-preview';
import { ClientContentStatusBadge } from '@/components/client-content-status-badge';
import { scheduleReturnQuery } from '@/components/client-schedule-navigation';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { formatWitaDateTime } from '@/lib/client-content-time';
import { cn } from '@/lib/utils';
import {
    destroy as cancelPublication,
    store as schedulePublication,
} from '@/routes/clients/content/publication';
import type {
    ClientDraft,
    ClientScheduleContext,
    MetaSummary,
} from '@/types/client-content';
import { contentTargets, formats } from '@/types/client-content';

const platformIcons = { facebook: Facebook, instagram: Instagram };

export function ClientContentDetails({
    clientId,
    connection,
    item,
    scheduleContext,
    rescheduleHref,
    bottomSheet = false,
    readOnly = false,
    onClose,
}: {
    clientId: number;
    connection: MetaSummary | null;
    item: ClientDraft;
    scheduleContext?: ClientScheduleContext;
    rescheduleHref?: string;
    bottomSheet?: boolean;
    readOnly?: boolean;
    onClose: () => void;
}) {
    const Header = bottomSheet ? SheetHeader : DialogHeader;
    const Title = bottomSheet ? SheetTitle : DialogTitle;
    const Description = bottomSheet ? SheetDescription : DialogDescription;
    const targets = contentTargets(item, connection);
    const caption =
        item.caption || (item.format === 'story' ? item.link_label : null);
    const publishTime = item.proposedAtIso;
    const showPublicationAction =
        item.canPublish ||
        item.status === 'scheduled' ||
        item.status === 'failed';
    const hasActions =
        !readOnly &&
        Boolean(rescheduleHref || item.insightUrl || showPublicationAction);

    const body = (
        <>
            <Header className="shrink-0 gap-0 border-b px-4 py-3.5 pr-16 text-left">
                <span aria-hidden="true" className="text-sm font-semibold">
                    Detail konten
                </span>
                <Title className="sr-only">{item.title}</Title>
                <Description className="sr-only">
                    Media, informasi konten, dan hasil publikasi.
                </Description>
            </Header>

            <div className="min-h-0 min-w-0 flex-1 overflow-y-auto overscroll-contain">
                <div
                    className={cn(
                        'grid min-w-0 items-start gap-5 p-4',
                        bottomSheet
                            ? !hasActions &&
                                  'pb-[max(1rem,env(safe-area-inset-bottom))]'
                            : 'grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)] gap-6 p-6',
                    )}
                >
                    <section
                        aria-label="Pratinjau media"
                        className={cn(
                            'min-w-0',
                            !bottomSheet && 'sticky top-0',
                        )}
                    >
                        <ClientContentMedia
                            key={item.id}
                            format={item.format}
                            files={item.media}
                            cover={item.coverUrl}
                            layout="detail"
                        />
                    </section>

                    <section
                        aria-label="Informasi konten"
                        className="grid min-w-0 gap-5"
                    >
                        <div className="grid min-w-0 gap-2">
                            {targets.length ? (
                                <ul
                                    aria-label="Akun tujuan"
                                    className="flex min-w-0 flex-wrap gap-2"
                                >
                                    {targets.map(({ key, label, name }) => {
                                        const Icon = platformIcons[key];

                                        return (
                                            <Badge
                                                key={key}
                                                asChild
                                                variant="outline"
                                                className="max-w-full min-w-0 whitespace-normal"
                                            >
                                                <li>
                                                    <Icon
                                                        aria-hidden="true"
                                                        className="shrink-0"
                                                    />
                                                    <span className="min-w-0 wrap-anywhere">
                                                        {name
                                                            ? label +
                                                              ' · ' +
                                                              name
                                                            : label}
                                                    </span>
                                                </li>
                                            </Badge>
                                        );
                                    })}
                                </ul>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    No accounts selected
                                </p>
                            )}

                            <div className="flex min-w-0 flex-wrap items-center gap-1.5 text-sm text-muted-foreground">
                                <span className="font-medium">
                                    {formats[item.format].label}
                                </span>
                                <span aria-hidden="true">·</span>
                                <ClientContentStatusBadge
                                    status={item.status}
                                />
                            </div>

                            {publishTime && (
                                <p className="text-sm wrap-anywhere text-muted-foreground tabular-nums">
                                    Publish time:{' '}
                                    <time dateTime={publishTime}>
                                        {formatWitaDateTime(publishTime)}
                                    </time>
                                </p>
                            )}
                        </div>

                        <div className="grid min-w-0 gap-3">
                            <h2 className="text-lg leading-snug font-bold wrap-anywhere">
                                <span className="text-sm font-medium text-muted-foreground">
                                    Judul:{' '}
                                </span>
                                {item.title}
                            </h2>
                            <div className="grid min-w-0 gap-1.5">
                                <h3 className="text-[11px] font-semibold tracking-wide uppercase">
                                    Caption
                                </h3>
                                <p className="text-sm leading-relaxed wrap-anywhere whitespace-pre-wrap text-muted-foreground">
                                    {caption || 'No caption'}
                                </p>
                            </div>
                        </div>

                        {item.music && (
                            <div className="grid min-w-0 gap-1.5">
                                <h3 className="text-[11px] font-semibold tracking-wide uppercase">
                                    Audio
                                </h3>
                                <div className="grid min-w-0 gap-2 rounded-md border bg-muted/30 p-2.5">
                                    <p className="flex min-w-0 items-center gap-1.5 text-sm wrap-anywhere">
                                        <Music
                                            className="size-4 shrink-0 text-muted-foreground"
                                            aria-hidden="true"
                                        />
                                        <span className="min-w-0">
                                            {item.music.name}
                                        </span>
                                    </p>
                                    <audio
                                        key={item.music.url}
                                        src={item.music.url}
                                        controls
                                        preload="metadata"
                                        aria-label={item.music.name}
                                        className="w-full"
                                    />
                                </div>
                            </div>
                        )}

                        {item.publications.length > 0 && (
                            <ClientPublicationResults
                                publications={item.publications}
                                readOnly={readOnly}
                            />
                        )}

                        {!readOnly && item.author && (
                            <p className="text-xs wrap-anywhere text-muted-foreground">
                                Created by {item.author}
                            </p>
                        )}
                    </section>
                </div>
            </div>

            {hasActions && (
                <footer className="flex shrink-0 flex-wrap items-start justify-end gap-2 border-t bg-background px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
                    {rescheduleHref && (
                        <Button asChild variant="outline">
                            <Link href={rescheduleHref}>
                                <CalendarDays aria-hidden="true" /> Ubah Jadwal
                            </Link>
                        </Button>
                    )}
                    {item.insightUrl && (
                        <Button asChild variant="outline">
                            <Link href={item.insightUrl}>
                                <ChartNoAxesColumn aria-hidden="true" /> Lihat
                                Insight
                            </Link>
                        </Button>
                    )}
                    {showPublicationAction && (
                        <Form
                            {...(item.canPublish
                                ? schedulePublication
                                : cancelPublication
                            ).form(
                                { client: clientId, contentItem: item.id },
                                { query: scheduleReturnQuery(scheduleContext) },
                            )}
                            className="max-w-full min-w-0"
                            options={{
                                preserveScroll: Boolean(scheduleContext),
                            }}
                            onSuccess={onClose}
                        >
                            {({ processing, errors }) => (
                                <div className="grid justify-items-end gap-2">
                                    <Button
                                        type="submit"
                                        variant={
                                            item.canPublish
                                                ? 'default'
                                                : 'outline'
                                        }
                                        disabled={processing}
                                    >
                                        {item.canPublish
                                            ? 'Schedule publish'
                                            : 'Return to draft'}
                                    </Button>
                                    <InputError
                                        role="alert"
                                        className="wrap-anywhere"
                                        message={errors.publication}
                                    />
                                </div>
                            )}
                        </Form>
                    )}
                </footer>
            )}
        </>
    );

    return bottomSheet ? (
        <Sheet open onOpenChange={(open) => !open && onClose()}>
            <SheetContent
                side="bottom"
                className="max-h-[92dvh] gap-0 overflow-clip rounded-t-xl [&>button]:top-1.5 [&>button]:right-2 [&>button]:size-11"
            >
                {body}
            </SheetContent>
        </Sheet>
    ) : (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="flex max-h-[90dvh] flex-col gap-0 overflow-clip p-0 sm:max-w-[min(72rem,calc(100vw-2rem))]">
                {body}
            </DialogContent>
        </Dialog>
    );
}

function ClientPublicationResults({
    publications,
    readOnly,
}: {
    publications: ClientDraft['publications'];
    readOnly: boolean;
}) {
    return (
        <section
            aria-label="Hasil Publikasi"
            className="grid min-w-0 gap-2.5 border-t pt-4"
        >
            <h3 className="text-sm font-semibold">Hasil Publikasi</h3>
            <ul className="min-w-0 divide-y rounded-lg border text-sm">
                {publications.map(({ platform, status, error, postId }) => {
                    const label =
                        platform === 'facebook' ? 'Facebook' : 'Instagram';
                    const Icon = platformIcons[platform];
                    const badgeStatus =
                        status === 'pending'
                            ? 'scheduled'
                            : status === 'review'
                              ? 'needs_review'
                              : status;

                    return (
                        <li key={platform} className="grid min-w-0 gap-2 p-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span className="flex items-center gap-1.5 font-medium">
                                    <Icon
                                        className="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    {label}
                                </span>
                                <ClientContentStatusBadge
                                    status={badgeStatus}
                                />
                            </div>
                            {!readOnly && error && (
                                <p className="text-xs wrap-anywhere text-destructive">
                                    {error}
                                </p>
                            )}
                            {!readOnly && postId && (
                                <details className="min-w-0 text-xs text-muted-foreground">
                                    <summary className="w-fit cursor-pointer rounded-sm font-medium hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none">
                                        Post ID
                                        <span className="sr-only">
                                            {' '}
                                            {label}
                                        </span>
                                    </summary>
                                    <p className="mt-1 wrap-anywhere">
                                        <code>{postId}</code>
                                    </p>
                                </details>
                            )}
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}
