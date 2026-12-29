import { Form, Link } from '@inertiajs/react';
import {
    ChartNoAxesColumn,
    Facebook,
    Instagram,
    Pencil,
    Trash2,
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
    bottomSheet = false,
    readOnly = false,
    onEdit,
    onDelete,
    onClose,
}: {
    clientId: number;
    connection: MetaSummary | null;
    item: ClientDraft;
    scheduleContext?: ClientScheduleContext;
    bottomSheet?: boolean;
    readOnly?: boolean;
    onEdit?: () => void;
    onDelete?: () => void;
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
    const editAction =
        item.status === 'draft' || item.canEditScheduled ? onEdit : undefined;
    const deleteAction =
        item.status === 'draft' ||
        item.status === 'scheduled' ||
        item.status === 'failed'
            ? onDelete
            : undefined;
    const hasActions =
        !readOnly &&
        Boolean(
            editAction ||
            deleteAction ||
            item.insightUrl ||
            showPublicationAction,
        );

    const body = (
        <>
            <Header className="shrink-0 gap-0 border-b px-4 py-3.5 pr-16 text-left">
                <span aria-hidden="true" className="text-sm font-semibold">
                    Content details
                </span>
                <Title className="sr-only">{item.title}</Title>
                <Description className="sr-only">
                    Media, content details and publication results.
                </Description>
            </Header>

            <div
                className={cn(
                    'min-h-0 min-w-0',
                    bottomSheet
                        ? 'flex-auto overflow-x-hidden overflow-y-auto overscroll-contain'
                        : 'flex-1 overflow-clip',
                )}
            >
                <div
                    className={cn(
                        'grid min-w-0',
                        bottomSheet
                            ? 'grid-cols-1 gap-5 p-4'
                            : 'h-full min-h-0 grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)] grid-rows-1 gap-6 p-6',
                        bottomSheet &&
                            !hasActions &&
                            'pb-[max(1rem,env(safe-area-inset-bottom))]',
                    )}
                >
                    <section
                        aria-label="Media preview"
                        className={cn(
                            'min-w-0',
                            !bottomSheet &&
                                'grid min-h-0 grid-cols-1 grid-rows-[minmax(0,1fr)_auto]',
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
                        aria-label="Content information"
                        tabIndex={bottomSheet ? undefined : 0}
                        className={cn(
                            'grid min-w-0 auto-rows-max grid-cols-1 content-start gap-5',
                            !bottomSheet &&
                                'min-h-0 overflow-x-hidden overflow-y-auto overscroll-contain pr-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset',
                        )}
                    >
                        <div className="grid min-w-0 gap-2">
                            {targets.length ? (
                                <ul
                                    aria-label="Publishing accounts"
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
                            <h2 className="grid min-w-0 gap-1.5">
                                <span className="text-[11px] font-semibold tracking-wide uppercase">
                                    Title
                                </span>
                                <span className="text-lg leading-snug font-bold wrap-anywhere">
                                    {item.title}
                                </span>
                            </h2>
                            <div className="grid min-w-0 gap-1.5">
                                <h3 className="text-[11px] font-semibold tracking-wide uppercase">
                                    Caption
                                </h3>
                                <p className="min-w-0 text-justify text-sm leading-relaxed wrap-anywhere whitespace-pre-wrap text-muted-foreground">
                                    {caption || 'No caption'}
                                </p>
                            </div>
                        </div>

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
                    {deleteAction && (
                        <Button
                            type="button"
                            variant="destructive"
                            className="mr-auto"
                            onClick={deleteAction}
                            aria-haspopup="dialog"
                        >
                            <Trash2 aria-hidden="true" /> Hapus
                        </Button>
                    )}
                    {editAction && (
                        <Button
                            type="button"
                            onClick={editAction}
                            aria-haspopup="dialog"
                        >
                            <Pencil aria-hidden="true" /> Edit
                        </Button>
                    )}
                    {item.insightUrl && (
                        <Button asChild variant="outline">
                            <Link href={item.insightUrl}>
                                <ChartNoAxesColumn aria-hidden="true" /> View
                                insights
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
            <DialogContent className="flex h-[min(90dvh,48rem)] flex-col gap-0 overflow-clip p-0 sm:max-w-[min(72rem,calc(100vw-2rem))]">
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
            aria-label="Publication results"
            className="grid min-w-0 gap-2.5 border-t pt-4"
        >
            <h3 className="text-sm font-semibold">Publication results</h3>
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
                                <p className="text-error text-xs wrap-anywhere">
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
