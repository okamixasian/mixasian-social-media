import { BulkDraftCard } from '@/components/bulk-draft-card';
import { ActionMenu } from '@/components/action-menu';
import { ClientContentCard } from '@/components/client-content-card';
import {
    clientScheduleHref,
    useClientScheduleNavigation,
} from '@/components/client-schedule-navigation';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { WorkspacePagination } from '@/components/workspace-page';
import type { PageData } from '@/components/workspace-page';
import type { BulkDraftSummary } from '@/lib/bulk-schedule';
import { contentLabel } from '@/lib/content-label';
import { create as bulkSchedule } from '@/routes/clients/bulk-schedule';
import type { ClientDraft, MetaSummary } from '@/types/client-content';
import { Link, usePage, usePoll } from '@inertiajs/react';
import { CalendarPlus, Plus } from 'lucide-react';
import { useEffect, useState } from 'react';

const viewButtonClass =
    'h-auto min-h-10 rounded-md px-2 py-1.5 text-center leading-tight data-[state=on]:bg-background data-[state=on]:text-foreground data-[state=on]:shadow-xs @sm:min-h-8 @sm:px-3';

export function ClientContentGrid({
    clientId,
    bulkDraftSummary,
    contents,
    connection,
    active,
    canDelete,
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
    onEdit: (draft: ClientDraft) => void;
    onDelete: (draft: ClientDraft) => void;
    onAdd: () => void;
    onPreview: (draft: ClientDraft) => void;
}) {
    const { url } = usePage();
    const [view, setView] = useState<'individual' | 'bulk'>(() =>
        new URLSearchParams(url.split('?')[1]).get('content_view') === 'bulk'
            ? 'bulk'
            : 'individual',
    );
    const showBulk = view === 'bulk';
    const batchCount = bulkDraftSummary ? 1 : 0;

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
                    <div className="flex flex-wrap items-center gap-2">
                        <Button asChild variant="outline" size="sm">
                            <Link href={bulkSchedule(clientId)}>
                                <CalendarPlus aria-hidden="true" /> Jadwal
                                massal
                            </Link>
                        </Button>
                        <Button size="sm" onClick={onAdd}>
                            <Plus aria-hidden="true" /> Add content
                        </Button>
                    </div>
                )}
            </header>
            <ToggleGroup
                type="single"
                aria-label="Tampilan konten"
                value={view}
                onValueChange={(value) => {
                    if (value === 'individual' || value === 'bulk')
                        setView(value);
                }}
                className="grid min-w-0 grid-cols-2 gap-1 rounded-md bg-muted p-1 @sm:w-fit @sm:justify-self-start"
            >
                <ToggleGroupItem value="individual" className={viewButtonClass}>
                    Konten Individual
                </ToggleGroupItem>
                <ToggleGroupItem value="bulk" className={viewButtonClass}>
                    Draf Massal ({batchCount})
                </ToggleGroupItem>
            </ToggleGroup>
            {showBulk && bulkDraftSummary ? (
                <BulkDraftCard
                    clientId={clientId}
                    draft={bulkDraftSummary}
                    canDelete={active}
                />
            ) : showBulk || contents.data.length === 0 ? (
                <Card className="border-dashed py-12 text-center text-sm text-muted-foreground shadow-none">
                    {showBulk ? 'Belum ada draf massal.' : 'No content yet.'}
                </Card>
            ) : (
                <ul className="grid min-w-0 gap-3">
                    {contents.data.map((item) => {
                        const openDetails = () => onPreview(item);
                        const scheduleLabel = item.proposedAt
                            ? 'Reschedule'
                            : 'Schedule';
                        const label = contentLabel(item);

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
                                                    'Details for ' + label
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
                                                            label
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
                                                    itemName={label}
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
            {!showBulk && <WorkspacePagination page={contents} />}
        </section>
    );
}
