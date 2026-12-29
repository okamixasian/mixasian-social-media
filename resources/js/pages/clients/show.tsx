import { Form, Link, router } from '@inertiajs/react';
import { FlaskConical } from 'lucide-react';
import { lazy, Suspense, useEffect, useState } from 'react';
import { ClientAgendaView } from '@/components/client-agenda';
import { ClientContentGrid } from '@/components/client-content-grid';
import { ClientMetaAccountCards } from '@/components/client-meta-accounts';
import { ClientMetaStatus } from '@/components/client-meta-status';
import {
    clientScheduleHref,
    useClientScheduleNavigation,
} from '@/components/client-schedule-navigation';
import { ClientWorkspacePage } from '@/components/client-workspace-page';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import { useIsMobile } from '@/hooks/use-mobile';
import { show } from '@/routes/clients';
import { destroy } from '@/routes/clients/content';
import type {
    ClientDraft,
    ClientTab,
    ClientWorkspace,
} from '@/types/client-content';

const ClearClientContent = lazy(() =>
    import('@/components/clear-client-content').then((module) => ({
        default: module.ClearClientContent,
    })),
);
const ClientInfo = lazy(() =>
    import('@/components/client-info').then((module) => ({
        default: module.ClientInfo,
    })),
);
const ClientInsightView = lazy(() =>
    import('@/components/client-insight-view').then((module) => ({
        default: module.ClientInsightView,
    })),
);
const ClientContentDetails = lazy(() =>
    import('@/components/client-content-details').then((module) => ({
        default: module.ClientContentDetails,
    })),
);
const ClientDraftDialog = lazy(() =>
    import('@/components/client-draft-dialog').then((module) => ({
        default: module.ClientDraftDialog,
    })),
);
const ClientMetaManagement = lazy(() =>
    import('@/components/client-meta-management').then((module) => ({
        default: module.ClientMetaManagement,
    })),
);
const ClientTestContentGenerator = lazy(() =>
    import('@/components/client-test-content-generator').then((module) => ({
        default: module.ClientTestContentGenerator,
    })),
);

function TabSkeleton() {
    return (
        <div
            aria-busy="true"
            aria-label="Memuat bagian"
            className="grid gap-4 rounded-lg border bg-card p-4 sm:p-5"
        >
            <Skeleton className="h-6 w-40" />
            <Skeleton className="h-24 w-full" />
            <Skeleton className="h-40 w-full" />
        </div>
    );
}

const scheduleTabs: { key: ClientTab; label: string }[] = [
    { key: 'publish', label: 'Schedule' },
    { key: 'content', label: 'Content' },
];

export default function ShowClient({
    client,
    connection,
    publishAccountPictures,
    metaManagement,
    metaActions,
    canManage,
    canShareSchedule,
    directMediaUpload,
    testGenerator,
    tab,
    insights,
    agenda,
    bulkDraftSummary,
    contents,
    selectedDraft,
    draftUnavailable,
    selectedPreview,
}: ClientWorkspace) {
    const [draft, setDraft] = useState<{
        item?: ClientDraft;
    } | null>(null);
    const [draftToDelete, setDraftToDelete] = useState<ClientDraft | null>(
        null,
    );
    const [previewItem, setPreview] = useState<ClientDraft | null>(null);
    const isMobile = useIsMobile();
    const { schedules, rememberSchedule } = useClientScheduleNavigation();
    const date = agenda?.date;
    const view = agenda?.view;
    const layout = agenda?.layout;
    const scheduleContext = date && view ? { date, view, layout } : undefined;

    useEffect(() => {
        if (date && view) rememberSchedule(client.id, { date, view, layout });
    }, [client.id, date, view, layout, rememberSchedule]);

    const requestedPreview = previewItem ?? selectedPreview;
    const currentAgendaContent = requestedPreview
        ? agenda?.days
              .flatMap((day) => day.slots)
              .find(({ content }) => content?.id === requestedPreview.id)
              ?.content
        : null;
    const preview =
        contents?.data.find((item) => item.id === requestedPreview?.id) ??
        currentAgendaContent ??
        requestedPreview;

    function closePreview() {
        setPreview(null);
        if (selectedPreview) {
            router.replace({
                url: show.url(client.id, {
                    query: {
                        tab: 'content',
                        page:
                            contents && contents.current_page > 1
                                ? contents.current_page
                                : undefined,
                    },
                }),
                props: (current) => ({ ...current, selectedPreview: null }),
                preserveScroll: true,
                preserveState: true,
            });
        }
    }

    return (
        <ClientWorkspacePage client={client} connection={connection}>
            <div className="mb-5">
                <ClientMetaStatus connection={connection} />
            </div>

            {(tab === 'publish' || tab === 'content') && (
                <nav
                    aria-label="Bagian jadwal"
                    className="mb-5 flex flex-wrap gap-1 border-b pb-2"
                >
                    {scheduleTabs.map(({ key, label }) => (
                        <Button
                            key={key}
                            asChild
                            variant={tab === key ? 'secondary' : 'ghost'}
                            size="sm"
                        >
                            <Link
                                prefetch
                                href={
                                    key === 'publish'
                                        ? clientScheduleHref(
                                              client.id,
                                              scheduleContext ??
                                                  schedules[client.id],
                                          )
                                        : show(client.id, {
                                              query: { tab: key },
                                          })
                                }
                                aria-current={tab === key ? 'page' : undefined}
                            >
                                {label}
                            </Link>
                        </Button>
                    ))}
                </nav>
            )}

            {tab === 'publish' && agenda && (
                <ClientAgendaView
                    clientName={client.name}
                    canShareSchedule={canShareSchedule}
                    clientId={client.id}
                    agenda={agenda}
                    connection={connection}
                    active={client.is_active}
                    selectedDraft={selectedDraft}
                    draftUnavailable={draftUnavailable}
                    onAdd={() => setDraft({})}
                    onPreview={setPreview}
                />
            )}
            {tab === 'content' && contents && (
                <ClientContentGrid
                    clientId={client.id}
                    bulkDraftSummary={bulkDraftSummary}
                    contents={contents}
                    connection={connection}
                    active={client.is_active}
                    canDelete={canManage}
                    generator={
                        testGenerator && (
                            <Suspense
                                fallback={
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled
                                    >
                                        <FlaskConical aria-hidden="true" />{' '}
                                        Generate Test Content
                                    </Button>
                                }
                            >
                                <ClientTestContentGenerator
                                    key={client.id}
                                    client={client}
                                    settings={testGenerator}
                                />
                            </Suspense>
                        )
                    }
                    onDelete={setDraftToDelete}
                    onEdit={(item) => setDraft({ item })}
                    onAdd={() => setDraft({})}
                    onPreview={setPreview}
                />
            )}
            {tab === 'insight' && insights && (
                <Suspense fallback={<TabSkeleton />}>
                    <ClientInsightView
                        clientId={client.id}
                        insights={insights}
                    />
                </Suspense>
            )}
            {tab === 'detail' && (
                <div className="grid gap-4">
                    <ClientMetaAccountCards
                        clientId={client.id}
                        connection={connection}
                    />
                    {canManage && !connection && metaActions && (
                        <Suspense fallback={<TabSkeleton />}>
                            <ClientMetaManagement
                                tab={tab}
                                client={client}
                                {...metaActions}
                            />
                        </Suspense>
                    )}
                </div>
            )}
            {tab === 'settings' && (
                <Suspense fallback={<TabSkeleton />}>
                    <div className="grid gap-4">
                        <ClientInfo
                            key={`${client.id}:${client.name}:${client.is_active ? 1 : 0}`}
                            client={client}
                            canManage={canManage}
                        />
                        {canManage && connection && metaActions && (
                            <ClientMetaManagement
                                tab={tab}
                                client={client}
                                {...metaActions}
                            />
                        )}
                        {canManage && (
                            <ClearClientContent
                                key={client.id}
                                clientId={client.id}
                            />
                        )}
                    </div>
                </Suspense>
            )}
            {tab === 'meta' && metaManagement && (
                <Suspense fallback={<TabSkeleton />}>
                    <ClientMetaManagement
                        tab={tab}
                        client={client}
                        {...metaManagement}
                    />
                </Suspense>
            )}

            {draft && (
                <Suspense fallback={null}>
                    <ClientDraftDialog
                        client={client}
                        connection={connection}
                        accountPictures={publishAccountPictures}
                        directMediaUpload={directMediaUpload}
                        draft={draft.item}
                        scheduleContext={scheduleContext}
                        onClose={() => setDraft(null)}
                    />
                </Suspense>
            )}
            {draftToDelete && (
                <Dialog
                    open
                    onOpenChange={(open) => !open && setDraftToDelete(null)}
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                {draftToDelete.status === 'draft'
                                    ? 'Hapus draf'
                                    : 'Hapus konten'}
                            </DialogTitle>
                            <DialogDescription className="wrap-anywhere">
                                Hapus {draftToDelete.title} beserta medianya?
                                {draftToDelete.proposedAt &&
                                    ' Slot jadwalnya akan kembali tersedia.'}
                            </DialogDescription>
                        </DialogHeader>
                        <Form
                            {...destroy.form({
                                client: client.id,
                                contentItem: draftToDelete.id,
                            })}
                            onSuccess={() => setDraftToDelete(null)}
                        >
                            {({ processing }) => (
                                <DialogFooter>
                                    <DialogClose asChild>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            Batal
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={processing}
                                    >
                                        {draftToDelete.status === 'draft'
                                            ? 'Hapus draf'
                                            : 'Hapus konten'}
                                    </Button>
                                </DialogFooter>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            )}
            {preview && (
                <Suspense fallback={null}>
                    <ClientContentDetails
                        clientId={client.id}
                        connection={connection}
                        item={preview}
                        scheduleContext={scheduleContext}
                        onEdit={() => {
                            closePreview();
                            setDraft({ item: preview });
                        }}
                        onDelete={
                            canManage
                                ? () => {
                                      closePreview();
                                      setDraftToDelete(preview);
                                  }
                                : undefined
                        }
                        bottomSheet={isMobile}
                        onClose={closePreview}
                    />
                </Suspense>
            )}
        </ClientWorkspacePage>
    );
}

ShowClient.layout = { showDesktopHeader: false };
