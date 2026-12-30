import { Form, Link, router, useForm, useHttp } from '@inertiajs/react';
import {
    ChartNoAxesColumn,
    Facebook,
    Instagram,
    Pencil,
    RefreshCw,
    Trash2,
} from 'lucide-react';
import { useRef, useState } from 'react';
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
    DialogFooter,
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
import { contentLabel, publicationStatus } from '@/lib/content-label';
import { cn } from '@/lib/utils';
import {
    destroy as cancelPublication,
    refresh as refreshPublication,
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
    const cancellation = item.cancellation;
    const showPublicationAction =
        item.canPublish || Boolean(cancellation?.scope);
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
                    Detail konten
                </span>
                <Title className="sr-only">{contentLabel(item)}</Title>
                <Description className="sr-only">
                    Media, detail konten, dan hasil publikasi.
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
                        aria-label="Pratinjau media"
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
                        aria-label="Informasi konten"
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
                                    aria-label="Akun publikasi"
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
                                    Tidak ada akun dipilih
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
                                    Waktu tayang:{' '}
                                    <time dateTime={publishTime}>
                                        {formatWitaDateTime(publishTime)}
                                    </time>
                                </p>
                            )}
                        </div>

                        <div className="grid min-w-0 gap-1.5">
                            <h2 className="text-[11px] font-semibold tracking-wide uppercase">
                                Caption
                            </h2>
                            <p className="min-w-0 text-justify text-sm leading-relaxed wrap-anywhere whitespace-pre-wrap text-muted-foreground">
                                {caption || 'Tanpa caption'}
                            </p>
                        </div>

                        {item.publications.length > 0 && (
                            <ClientPublicationResults
                                clientId={clientId}
                                contentId={item.id}
                                publications={item.publications}
                                readOnly={readOnly}
                            />
                        )}

                        {!readOnly && item.author && (
                            <p className="text-xs wrap-anywhere text-muted-foreground">
                                Dibuat oleh {item.author}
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
                                <ChartNoAxesColumn aria-hidden="true" /> Lihat
                                insight
                            </Link>
                        </Button>
                    )}
                    {item.canPublish && (
                        <Form
                            {...schedulePublication.form(
                                { client: clientId, contentItem: item.id },
                                { query: scheduleReturnQuery(scheduleContext) },
                            )}
                            className="max-w-full min-w-0"
                            options={{ preserveScroll: true }}
                            onSuccess={onClose}
                        >
                            {({ processing, errors }) => (
                                <div className="grid justify-items-end gap-2">
                                    <Button type="submit" disabled={processing}>
                                        Jadwalkan publikasi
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
                    {cancellation?.scope && (
                        <CancelSchedule
                            key={cancellation.version}
                            scope={cancellation.scope}
                            version={cancellation.version}
                            failed={item.status === 'failed'}
                            url={cancelPublication.url(
                                { client: clientId, contentItem: item.id },
                                { query: scheduleReturnQuery(scheduleContext) },
                            )}
                            onSuccess={onClose}
                        />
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

function CancelSchedule({
    scope,
    version,
    failed,
    url,
    onSuccess,
}: {
    scope: 'all' | 'facebook' | 'instagram';
    version: string;
    failed: boolean;
    url: string;
    onSuccess: () => void;
}) {
    const [open, setOpen] = useState(false);
    const [failure, setFailure] = useState(false);
    const sending = useRef(false);
    const form = useForm({ scope, version });
    const platform =
        scope === 'facebook'
            ? 'Facebook'
            : scope === 'instagram'
              ? 'Instagram'
              : null;
    const label = platform
        ? 'Batalkan Jadwal ' + platform
        : failed
          ? 'Kembalikan ke Draf'
          : 'Batalkan Jadwal';

    function submit() {
        if (sending.current) return;
        sending.current = true;
        setFailure(false);
        form.delete(url, {
            preserveScroll: true,
            onSuccess,
            onNetworkError: () => {
                setFailure(true);
                return false;
            },
            onHttpException: () => {
                setFailure(true);
                return false;
            },
            onFinish: () => {
                sending.current = false;
            },
        });
    }

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!sending.current) setOpen(next);
            }}
        >
            <Button
                type="button"
                variant="outline"
                aria-haspopup="dialog"
                disabled={form.processing}
                onClick={() => {
                    form.clearErrors();
                    setFailure(false);
                    setOpen(true);
                }}
            >
                {label}
            </Button>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {platform
                            ? 'Batalkan jadwal ' + platform + '?'
                            : failed
                              ? 'Kembalikan ke draf?'
                              : 'Batalkan jadwal?'}
                    </DialogTitle>
                    <DialogDescription>
                        {platform
                            ? 'Hanya jadwal ' +
                              platform +
                              ' yang akan dibatalkan. Hasil publikasi lain tetap disimpan. Konten ini tidak akan kembali ke draf.'
                            : failed
                              ? 'Konten yang gagal akan dikembalikan ke draf. Media dan caption Anda tetap disimpan.'
                              : 'Publikasi terjadwal akan dibatalkan dan konten dikembalikan ke draf. Media dan caption Anda tetap disimpan.'}
                    </DialogDescription>
                </DialogHeader>
                <InputError
                    role="alert"
                    message={
                        Object.values(form.errors)[0] ??
                        (failure
                            ? 'Pembatalan belum dapat dipastikan. Periksa hasil publikasi sebelum mencoba lagi.'
                            : undefined)
                    }
                />
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={form.processing}
                        onClick={() => setOpen(false)}
                    >
                        {failed && !platform ? 'Batal' : 'Pertahankan Jadwal'}
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        disabled={form.processing}
                        onClick={submit}
                    >
                        {form.processing ? 'Mohon tunggu…' : label}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function ClientPublicationResults({
    clientId,
    contentId,
    publications,
    readOnly,
}: {
    clientId: number;
    contentId: number;
    publications: ClientDraft['publications'];
    readOnly: boolean;
}) {
    return (
        <section
            aria-label="Hasil publikasi"
            className="grid min-w-0 gap-2.5 border-t pt-4"
        >
            <h3 className="text-sm font-semibold">Hasil publikasi</h3>
            <ul className="min-w-0 divide-y rounded-lg border text-sm">
                {publications.map((publication) => (
                    <PublicationResult
                        key={`${contentId}-${publication.platform}-${publication.refreshId ?? publication.status}`}
                        clientId={clientId}
                        contentId={contentId}
                        publication={publication}
                        readOnly={readOnly}
                    />
                ))}
            </ul>
        </section>
    );
}

function PublicationResult({
    clientId,
    contentId,
    publication,
    readOnly,
}: {
    clientId: number;
    contentId: number;
    publication: ClientDraft['publications'][number];
    readOnly: boolean;
}) {
    const { platform, status, error, postId, coverMessage, refreshId } =
        publication;
    const label = platform === 'facebook' ? 'Facebook' : 'Instagram';
    const Icon = platformIcons[platform];
    const badgeStatus = publicationStatus(status);
    const request = useHttp<
        Record<string, never>,
        { message: string | null }
    >();
    const inFlight = useRef(false);
    const [feedback, setFeedback] = useState<string | null>(null);

    async function checkStatus() {
        if (readOnly || !refreshId || inFlight.current) return;

        inFlight.current = true;
        setFeedback(null);
        const page = window.location.href;
        try {
            const result = await request.submit(
                refreshPublication([clientId, contentId, refreshId]),
            );
            setFeedback(result.message);
            if (window.location.href === page) {
                router.reload({
                    only: [
                        'contents',
                        'selectedPreview',
                        'agenda',
                        'selectedDraft',
                        'draftUnavailable',
                    ],
                    showProgress: false,
                });
            }
        } catch {
            setFeedback(
                `Could not check the ${label} publication. Please try again.`,
            );
        } finally {
            inFlight.current = false;
        }
    }

    return (
        <li className="grid min-w-0 gap-2 p-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="flex items-center gap-1.5 font-medium">
                        <Icon
                            className="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        {label}
                    </span>
                    {!readOnly && refreshId != null && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="gap-1.5 text-xs"
                            aria-label={`${request.processing ? 'Memeriksa' : 'Periksa Status'} ${label}`}
                            disabled={request.processing}
                            onClick={checkStatus}
                        >
                            <RefreshCw
                                aria-hidden="true"
                                className={cn(
                                    'size-3.5',
                                    request.processing &&
                                        'motion-safe:animate-spin',
                                )}
                            />
                            {request.processing
                                ? 'Memeriksa…'
                                : 'Refresh Status'}
                        </Button>
                    )}
                </div>
                <ClientContentStatusBadge
                    status={badgeStatus}
                    label={
                        badgeStatus === 'waiting_for_confirmation'
                            ? 'Waiting for confirmation'
                            : undefined
                    }
                />
            </div>
            {!readOnly && (feedback || error) && (
                <p role="status" className="text-error text-xs wrap-anywhere">
                    {feedback ?? error}
                </p>
            )}
            {!readOnly &&
                platform === 'instagram' &&
                status === 'published' &&
                !postId && (
                    <p className="text-xs text-muted-foreground">
                        Post ID unavailable
                    </p>
                )}
            {!readOnly && coverMessage && (
                <p className="text-xs wrap-anywhere text-muted-foreground">
                    {coverMessage}
                </p>
            )}
            {!readOnly && postId && (
                <details className="min-w-0 text-xs text-muted-foreground">
                    <summary className="w-fit cursor-pointer rounded-sm font-medium hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none">
                        Post ID
                        <span className="sr-only"> {label}</span>
                    </summary>
                    <p className="mt-1 wrap-anywhere">
                        <code>{postId}</code>
                    </p>
                </details>
            )}
        </li>
    );
}
