import type { BulkDraftSummary } from '@/lib/bulk-schedule';
import { BulkDraftCard } from '@/components/bulk-draft-card';
import { create as bulkSchedule } from '@/routes/clients/bulk-schedule';
import { Link, usePoll } from '@inertiajs/react';
import { CalendarPlus, Plus } from 'lucide-react';
import { useEffect } from 'react';
import type { ReactNode } from 'react';
import { ActionMenu } from '@/components/action-menu';
import { ClientContentCard } from '@/components/client-content-card';
import {
    clientScheduleHref,
    useClientScheduleNavigation,
} from '@/components/client-schedule-navigation';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { WorkspacePagination } from '@/components/workspace-page';
import type { PageData } from '@/components/workspace-page';
import type { ClientDraft, MetaSummary } from '@/types/client-content';

export function ClientContentGrid({
    clientId,
    bulkDraftSummary,
    contents,
    connection,
    active,
    canDelete,
    generator,
    onEdit,
    onDelete,
    onAdd,
    onPreview,
}: {
    clientId: number;
    bulkDraftSummary: BulkDraftSummary | null;
    contents: PageData<ClientDraft>;
    connection: MetaSummary | null;
    active: boolean;
    canDelete: boolean;
    generator?: ReactNode;
    onEdit: (draft: ClientDraft) => void;
    onDelete: (draft: ClientDraft) => void;
    onAdd: () => void;
    onPreview: (draft: ClientDraft) => void;
}) {
    const hasActivePublication = contents.data.some(
        (item) => item.status === 'scheduled' || item.status === 'publishing',
    );
    const { start, stop } = usePoll(
        15000,
        { only: ['contents', 'selectedPreview', 'bulkDraftSummary'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (hasActivePublication) {
            start();
        } else {
            stop();
        }
    }, [hasActivePublication, start, stop]);

    const { schedules } = useClientScheduleNavigation();

    return (
        <section
            aria-labelledby="client-content-heading"
            className="@container grid min-w-0 gap-4"
        >
            <header className="flex flex-wrap items-center justify-between gap-3">
                <h2 id="client-content-heading" className="font-semibold">
                    Client content
                </h2>
                {active && (
                    <div className="flex flex-wrap gap-2">
                        {generator}
                        <>
                            <Button asChild variant="outline" size="sm">
                                <Link href={bulkSchedule(clientId)}>
                                    Jadwal massal
                                </Link>
                            </Button>
                            <Button size="sm" onClick={onAdd}>
                                <Plus aria-hidden="true" /> Add content
                            </Button>
                        </>
                    </div>
                )}
            </header>
            {bulkDraftSummary && (
                <BulkDraftCard clientId={clientId} draft={bulkDraftSummary} />
            )}
            {contents.data.length === 0 ? (
                !bulkDraftSummary && (
                    <Card className="border-dashed py-12 text-center text-sm text-muted-foreground shadow-none">
                        No content yet.
                    </Card>
                )
            ) : (
                <ul className="grid min-w-0 gap-3">
                    {contents.data.map((item) => {
                        const openDetails = () => onPreview(item);
                        const scheduleLabel = item.proposedAt
                            ? 'Reschedule'
                            : 'Schedule';

                        return (
                            <li
                                key={item.id}
                                className="min-w-0 [contain-intrinsic-size:auto_180px] [content-visibility:auto]"
                            >
                                <ClientContentCard
                                    onPreview={() => onPreview(item)}
                                    item={item}
                                    connection={connection}
                                    variant="content"
                                    actions={
                                        <>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                aria-haspopup="dialog"
                                                aria-label={
                                                    'Details for ' + item.title
                                                }
                                                onClick={openDetails}
                                            >
                                                Details
                                            </Button>
                                            {active && item.canReschedule && (
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    size="sm"
                                                >
                                                    <Link
                                                        href={clientScheduleHref(
                                                            clientId,
                                                            item.proposedAt
                                                                ? undefined
                                                                : schedules[
                                                                      clientId
                                                                  ],
                                                            item.id,
                                                        )}
                                                        aria-label={
                                                            scheduleLabel +
                                                            ' ' +
                                                            item.title
                                                        }
                                                    >
                                                        <CalendarPlus aria-hidden="true" />{' '}
                                                        {scheduleLabel}
                                                    </Link>
                                                </Button>
                                            )}
                                            {(item.status === 'draft' ||
                                                ((item.status === 'scheduled' ||
                                                    item.status === 'failed') &&
                                                    canDelete)) && (
                                                <ActionMenu
                                                    itemName={item.title}
                                                    onEdit={
                                                        item.status === 'draft'
                                                            ? () => onEdit(item)
                                                            : undefined
                                                    }
                                                    onDelete={
                                                        canDelete
                                                            ? () =>
                                                                  onDelete(item)
                                                            : undefined
                                                    }
                                                >
                                                    {item.status === 'draft' &&
                                                        item.canPublish && (
                                                            <DropdownMenuItem
                                                                onSelect={
                                                                    openDetails
                                                                }
                                                            >
                                                                <CalendarPlus aria-hidden="true" />{' '}
                                                                Schedule publish
                                                            </DropdownMenuItem>
                                                        )}
                                                </ActionMenu>
                                            )}
                                        </>
                                    }
                                />
                            </li>
                        );
                    })}
                </ul>
            )}
            <WorkspacePagination page={contents} />
        </section>
    );
}
