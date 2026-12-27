import { Form, Link, router } from '@inertiajs/react';
import { ArrowLeft, FlaskConical, Link2 } from 'lucide-react';
import { lazy, Suspense, useEffect, useState } from 'react';
import { ClientAgendaView } from '@/components/client-agenda';
import { ClientContentGrid } from '@/components/client-content-grid';
import { ClientMetaStatus } from '@/components/client-meta-status';
import {
    clientScheduleHref,
    useClientScheduleNavigation,
} from '@/components/client-schedule-navigation';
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
import { WorkspacePage } from '@/components/workspace-page';
import { useIsMobile } from '@/hooks/use-mobile';
import { index, show } from '@/routes/clients';
import { destroy } from '@/routes/clients/content';
import type {
    ClientDraft,
    ClientTab,
    ClientWorkspace,
    ScheduleDay,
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
const ClientScheduleDraftDialog = lazy(() =>
    import('@/components/client-schedule-draft-dialog').then((module) => ({
        default: module.ClientScheduleDraftDialog,
    })),
);
const ClientTestContentGenerator = lazy(() =>
    import('@/components/client-test-content-generator').then((module) => ({
        default: module.ClientTestContentGenerator,
    })),
);
const ClientWeeklySchedule = lazy(() =>
    import('@/components/client-weekly-schedule').then((module) => ({
        default: module.ClientWeeklySchedule,
    })),
);

function weeklyScheduleKey(clientId: number, schedule: ScheduleDay[]) {
    return `${clientId}:${schedule
        .map((day) => `${day.enabled ? '1' : '0'}${day.times.join(',')}`)
        .join('|')}`;
}

function TabSkeleton() {
    return (
        <div
            aria-busy="true"
            aria-label="Loading section"
            className="grid gap-4 rounded-lg border bg-card p-4 sm:p-5"
        >
            <Skeleton className="h-6 w-40" />
            <Skeleton className="h-24 w-full" />
            <Skeleton className="h-40 w-full" />
        </div>
    );
}

const tabs: { key: ClientTab; label: string }[] = [
    { key: 'publish', label: 'Schedule' },
    { key: 'content', label: 'Content' },
    { key: 'insight', label: 'Insight' },
    { key: 'detail', label: 'Detail Account' },
    { key: 'meta', label: 'Manage Meta' },
];

export default function ShowClient({
    client,
    connection,
    publishAccountPictures,
    metaManagement,
    canManage,
    directMediaUpload,
    testGenerator,
    tab,
    insights,
    weeklySchedule,
    agenda,
    contents,
    selectedDraft,
    draftUnavailable,
    selectedPreview,
    unscheduledDrafts,
}: ClientWorkspace) {
    const [draft, setDraft] = useState<{
        slot: string | null;
        item?: ClientDraft;
    } | null>(null);
    const [draftToDelete, setDraftToDelete] = useState<ClientDraft | null>(
        null,
    );
    const [chosenSlot, setChosenSlot] = useState<{
        slot: string;
        forSelectedDraft: boolean;
    } | null>(null);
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
    const availableTabs = canManage
        ? tabs
        : tabs.filter(({ key }) => key !== 'meta');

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
        <WorkspacePage
            title={client.name}
            action={
                <div className="flex flex-wrap gap-2">
                    <Button asChild variant="ghost">
                        <Link href={index()}>
                            <ArrowLeft /> Client Account
                        </Link>
                    </Button>
                    {canManage && tab !== 'meta' && (
                        <Button asChild variant="outline">
                            <Link
                                href={show(client.id, {
                                    query: { tab: 'meta' },
                                })}
                            >
                                <Link2 />{' '}
                                {connection ? 'Manage Meta' : 'Connect Meta'}
                            </Link>
                        </Button>
                    )}
                </div>
            }
        >
            <div className="mb-5">
                <ClientMetaStatus connection={connection} />
            </div>

            <nav
                aria-label="Client account sections"
                className="mb-5 flex flex-wrap gap-1 border-b pb-2"
            >
                {availableTabs.map(({ key, label }) => (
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
                                    : show(client.id, { query: { tab: key } })
                            }
                            aria-current={tab === key ? 'page' : undefined}
                        >
                            {label}
                        </Link>
                    </Button>
                ))}
            </nav>

            {tab === 'publish' && agenda && (
                <ClientAgendaView
                    clientId={client.id}
                    agenda={agenda}
                    connection={connection}
                    active={client.is_active}
                    selectedDraft={selectedDraft}
                    draftUnavailable={draftUnavailable}
                    hasUnscheduledDrafts={unscheduledDrafts.length > 0}
                    onChoose={(slot) =>
                        setChosenSlot({
                            slot,
                            forSelectedDraft: selectedDraft !== null,
                        })
                    }
                    onAdd={(slot) => setDraft({ slot })}
                    onPreview={setPreview}
                />
            )}
            {tab === 'content' && contents && (
                <ClientContentGrid
                    clientId={client.id}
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
                    onEdit={(item) => setDraft({ slot: null, item })}
                    onAdd={() => setDraft({ slot: null })}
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
            {tab === 'detail' && weeklySchedule && (
                <Suspense fallback={<TabSkeleton />}>
                    <div className="grid gap-4">
                        <ClientInfo
                            key={`${client.id}:${client.name}:${client.is_active ? 1 : 0}`}
                            client={client}
                            canManage={canManage}
                        />
                        <ClientWeeklySchedule
                            key={weeklyScheduleKey(client.id, weeklySchedule)}
                            clientId={client.id}
                            canManage={canManage}
                            weeklySchedule={weeklySchedule}
                        />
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
                    <ClientMetaManagement client={client} {...metaManagement} />
                </Suspense>
            )}

            {draft && (
                <Suspense fallback={null}>
                    <ClientDraftDialog
                        client={client}
                        connection={connection}
                        accountPictures={publishAccountPictures}
                        directMediaUpload={directMediaUpload}
                        slot={draft.slot}
                        draft={draft.item}
                        scheduleContext={scheduleContext}
                        onClose={() => setDraft(null)}
                    />
                </Suspense>
            )}
            {chosenSlot &&
                !(chosenSlot.forSelectedDraft && draftUnavailable) && (
                    <Suspense fallback={null}>
                        <ClientScheduleDraftDialog
                            clientId={client.id}
                            drafts={unscheduledDrafts}
                            selectedDraft={selectedDraft}
                            slot={chosenSlot.slot}
                            scheduleContext={scheduleContext}
                            onAdd={
                                selectedDraft
                                    ? undefined
                                    : () => {
                                          setDraft({ slot: chosenSlot.slot });
                                          setChosenSlot(null);
                                      }
                            }
                            onClose={() => setChosenSlot(null)}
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
                            <DialogTitle>Delete draft</DialogTitle>
                            <DialogDescription className="wrap-anywhere">
                                Delete {draftToDelete.title} and its media?
                                {draftToDelete.proposedAt &&
                                    ' Its agenda slot will become available.'}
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
                                            Cancel
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={processing}
                                    >
                                        Delete draft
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
                        rescheduleHref={
                            tab === 'publish' && preview.canReschedule
                                ? clientScheduleHref(
                                      client.id,
                                      scheduleContext,
                                      preview.id,
                                  )
                                : undefined
                        }
                        bottomSheet={isMobile}
                        onClose={closePreview}
                    />
                </Suspense>
            )}
        </WorkspacePage>
    );
}

ShowClient.layout = { showDesktopHeader: false };
