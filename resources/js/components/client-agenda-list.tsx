import { ClientContentCard } from '@/components/client-content-card';
import { contentLabel } from '@/lib/content-label';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { calendarDate, fullDate } from '@/lib/calendar';
import { cn } from '@/lib/utils';
import type {
    ClientAgenda,
    ClientDraft,
    ClientScheduleLayout,
    MetaSummary,
    Slot,
} from '@/types/client-content';

type AgendaRowActions = {
    connection: MetaSummary | null;
    readOnly?: boolean;
    onPreview: (content: ClientDraft) => void;
};

export function ClientAgendaList({
    agenda,
    selectedDateOnly,
    ...rowActions
}: AgendaRowActions & {
    agenda: ClientAgenda;
    selectedDateOnly: boolean;
}) {
    const layout = agenda.layout ?? 'list';
    const showDayCards = layout === 'list' && !rowActions.readOnly;
    const dates = agenda.days
        .filter(({ date }) =>
            selectedDateOnly
                ? date === agenda.date
                : date >= agenda.start && date <= agenda.end,
        )
        .filter(({ slots }) => slots.length > 0);

    return (
        <section className="grid min-w-0 gap-5" aria-label="Schedule list">
            {dates.map(({ date, slots }) => {
                const headingId = 'schedule-day-' + date;
                const heading = (
                    <h3
                        id={headingId}
                        className={cn(
                            'text-sm font-semibold wrap-anywhere',
                            date === agenda.date && 'text-primary',
                        )}
                    >
                        <time dateTime={date}>
                            {fullDate.format(calendarDate(date))}
                        </time>
                    </h3>
                );
                const rows = (
                    <ClientAgendaRows
                        slots={slots}
                        layout={layout}
                        {...rowActions}
                    />
                );

                return showDayCards ? (
                    <Card
                        key={date}
                        role="region"
                        aria-labelledby={headingId}
                        className="min-w-0 gap-0 py-0 shadow-none"
                    >
                        <CardHeader className="min-w-0 border-b border-border px-3 py-2.5 sm:px-4 sm:py-3">
                            {heading}
                        </CardHeader>
                        <CardContent className="min-w-0 p-2 sm:p-4">
                            {rows}
                        </CardContent>
                    </Card>
                ) : (
                    <section
                        key={date}
                        className="grid min-w-0 gap-2"
                        aria-labelledby={headingId}
                    >
                        {heading}
                        {rows}
                    </section>
                );
            })}
            {dates.length === 0 && (
                <p className="rounded-lg border border-dashed bg-card px-3 py-6 text-center text-sm text-muted-foreground">
                    {selectedDateOnly ? (
                        <>
                            Nothing scheduled for{' '}
                            <time dateTime={agenda.date}>
                                {fullDate.format(calendarDate(agenda.date))}
                            </time>
                            .
                        </>
                    ) : (
                        'No content scheduled for this period.'
                    )}
                </p>
            )}
        </section>
    );
}

export function ClientAgendaRows({
    slots,
    layout = 'schedule',
    connection,
    onPreview,
}: AgendaRowActions & { slots: Slot[]; layout?: ClientScheduleLayout }) {
    return (
        <ol className="@container grid min-w-0 gap-3">
            {slots.map(({ time, content }) => (
                <li key={content.id} className="relative min-w-0">
                    <ClientContentCard
                        variant={layout === 'list' ? 'agenda' : 'calendar'}
                        item={content}
                        connection={connection}
                        onPreview={() => onPreview(content)}
                        previewLabel={
                            'View details for ' +
                            contentLabel(content) +
                            ' · ' +
                            time +
                            ' WITA'
                        }
                    />
                </li>
            ))}
        </ol>
    );
}
