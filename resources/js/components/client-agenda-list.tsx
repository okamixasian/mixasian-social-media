import { CalendarPlus, Plus } from 'lucide-react';
import { ClientContentCard } from '@/components/client-content-card';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type {
    ClientAgenda,
    ClientDraft,
    MetaSummary,
    Slot,
} from '@/types/client-content';

const dateLabel = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'full',
    timeZone: 'UTC',
});

type AgendaRowActions = {
    connection: MetaSummary | null;
    choosingDraft: boolean;
    readOnly?: boolean;
    onSlot: (slot: string) => void;
    onPreview: (content: ClientDraft) => void;
};

export function ClientAgendaList({
    agenda,
    selectedDateOnly,
    canSchedule,
    ...rowActions
}: AgendaRowActions & {
    agenda: ClientAgenda;
    selectedDateOnly: boolean;
    canSchedule: boolean;
}) {
    const dates = agenda.days
        .filter(({ date }) =>
            selectedDateOnly
                ? date === agenda.date
                : date >= agenda.start && date <= agenda.end,
        )
        .map(({ date, slots }) => ({
            date,
            slots: slots.filter(
                ({ content, available }) =>
                    content ||
                    (canSchedule && !rowActions.readOnly && available),
            ),
        }))
        .filter(({ slots }) => slots.length > 0);

    return (
        <section className="grid min-w-0 gap-5" aria-label="Daftar agenda">
            {dates.map(({ date, slots }) => (
                <section
                    key={date}
                    className="grid min-w-0 gap-2"
                    aria-labelledby={'schedule-day-' + date}
                >
                    <h3
                        id={'schedule-day-' + date}
                        className={cn(
                            'text-sm font-semibold wrap-anywhere',
                            date === agenda.date && 'text-primary',
                        )}
                    >
                        <time dateTime={date}>
                            {dateLabel.format(new Date(date + 'T00:00:00Z'))}
                        </time>
                    </h3>
                    <ClientAgendaRows slots={slots} {...rowActions} />
                </section>
            ))}
            {dates.length === 0 && (
                <p className="rounded-lg border border-dashed bg-card px-3 py-6 text-center text-sm text-muted-foreground">
                    {selectedDateOnly ? (
                        <>
                            Tidak ada jadwal pada{' '}
                            <time dateTime={agenda.date}>
                                {dateLabel.format(
                                    new Date(agenda.date + 'T00:00:00Z'),
                                )}
                            </time>
                            .
                        </>
                    ) : (
                        'Tidak ada konten atau slot tersedia pada periode ini.'
                    )}
                </p>
            )}
        </section>
    );
}

export function ClientAgendaRows({
    slots,
    connection,
    choosingDraft,
    readOnly = false,
    onSlot,
    onPreview,
}: AgendaRowActions & { slots: Slot[] }) {
    const detailsLabel = readOnly ? 'Lihat Detail' : 'Details';
    const slotLabel = choosingDraft ? 'Pilih slot' : 'Tambah konten';
    const SlotIcon = choosingDraft ? CalendarPlus : Plus;

    return (
        <ol className="@container grid min-w-0 gap-3">
            {slots.map(({ time, slot, content }) => {
                const dateTime = slot.replace(' ', 'T') + ':00+08:00';

                return (
                    <li key={slot} className="min-w-0">
                        {content ? (
                            <ClientContentCard
                                item={content}
                                connection={connection}

                                actions={
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        className="after:absolute after:inset-0 after:rounded-lg"
                                        aria-haspopup="dialog"
                                        aria-label={
                                            detailsLabel + ' · ' + content.title
                                        }
                                        onClick={() => onPreview(content)}
                                    >
                                        {detailsLabel}
                                    </Button>
                                }
                            />
                        ) : (
                            !readOnly && (
                                <div className="flex min-w-0 flex-wrap items-center gap-2 rounded-lg border border-dashed bg-card p-2 sm:gap-3">
                                    <time
                                        dateTime={dateTime}
                                        className="px-1 text-xs font-semibold tabular-nums"
                                    >
                                        {time} WITA
                                    </time>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        aria-label={
                                            slotLabel + ' · ' + slot + ' WITA'
                                        }
                                        onClick={() => onSlot(slot)}
                                    >
                                        <SlotIcon aria-hidden="true" />{' '}
                                        {slotLabel}
                                    </Button>
                                </div>
                            )
                        )}
                    </li>
                );
            })}
        </ol>
    );
}
