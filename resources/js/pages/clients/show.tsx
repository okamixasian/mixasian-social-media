import { Form, Link, router } from '@inertiajs/react';
import { ArrowLeft, Link2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ClearClientContent } from '@/components/clear-client-content';
import { ClientAgendaView } from '@/components/client-agenda';
import { ClientInfo } from '@/components/client-info';
import { ClientInsightView } from '@/components/client-insight-view';
import { ClientContentGrid } from '@/components/client-content-grid';
import { ClientContentDetails } from '@/components/client-content-details';
import { ClientDraftDialog } from '@/components/client-draft-dialog';
import { ClientMetaManagement } from '@/components/client-meta-management';
import { ClientMetaStatus } from '@/components/client-meta-status';
import {
    clientScheduleHref,
    useClientScheduleNavigation,
} from '@/components/client-schedule-navigation';
import { ClientScheduleDraftDialog } from '@/components/client-schedule-draft-dialog';
import { ClientTestContentGenerator } from '@/components/client-test-content-generator';
import { ClientWeeklySchedule } from '@/components/client-weekly-schedule';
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
import { WorkspacePage } from '@/components/workspace-page';
import { useIsMobile } from '@/hooks/use-mobile';
import { index, show } from '@/routes/clients';
import { destroy } from '@/routes/clients/content';
import type {
    ClientDraft,
    ClientTab,
    ClientWorkspace,
} from '@/types/client-content';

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
                            <ClientTestContentGenerator
                                key={client.id}
                                client={client}
                                settings={testGenerator}
                            />
                        )
                    }
                    onDelete={setDraftToDelete}
                    onEdit={(item) => setDraft({ slot: null, item })}
                    onAdd={() => setDraft({ slot: null })}
                    onPreview={setPreview}
                />
            )}
            {tab === 'insight' && insights && (
                <ClientInsightView clientId={client.id} insights={insights} />
            )}
            {tab === 'detail' && weeklySchedule && (
                <div className="grid gap-4">
                    <ClientInfo
                        key={JSON.stringify(client)}
                        client={client}
                        canManage={canManage}
                    />
                    <ClientWeeklySchedule
                        key={JSON.stringify(weeklySchedule)}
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
            )}

            {tab === 'meta' && metaManagement && (
                <ClientMetaManagement client={client} {...metaManagement} />
            )}

            {draft && (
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
            )}
            {chosenSlot &&
                !(chosenSlot.forSelectedDraft && draftUnavailable) && (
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
            )}
        </WorkspacePage>
    );
}

ShowClient.layout = { showDesktopHeader: false };
