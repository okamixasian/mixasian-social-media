import { ClientScheduleActions } from '@/components/client-schedule-actions';
import { contentLabel } from '@/lib/content-label';
import { Link, router, usePoll } from '@inertiajs/react';
import { CalendarDays, ChevronLeft, ChevronRight, List } from 'lucide-react';
import { useRef } from 'react';
import { ClientAgendaList } from '@/components/client-agenda-list';
import { ClientContentCard } from '@/components/client-content-card';
import { ClientMobileAgendaNavigation } from '@/components/client-mobile-agenda';
import {
    ClientMobileScheduleCalendar,
    ClientScheduleCalendar,
} from '@/components/client-schedule-calendar';
import { clientScheduleHref } from '@/components/client-schedule-navigation';
import { Button } from '@/components/ui/button';
import { useIsMobile } from '@/hooks/use-mobile';
import type {
    ClientAgenda,
    ClientDraft,
    ClientScheduleContext,
    ClientScheduleLayout,
    MetaSummary,
} from '@/types/client-content';

const layouts = [
    { value: 'list', label: 'List', Icon: List },
    { value: 'schedule', label: 'Schedule', Icon: CalendarDays },
] as const;

export function ClientAgendaView({
    clientId,
    clientName,
    canShareSchedule = false,
    agenda,
    connection,
    active,
    readOnly = false,
    hrefForDate,
    selectedDraft,
    draftUnavailable,
    onAdd,
    onPreview,
}: {
    clientId: number;
    clientName: string;
    canShareSchedule?: boolean;
    agenda: ClientAgenda;
    connection: MetaSummary | null;
    active: boolean;
    readOnly?: boolean;
    hrefForDate?: (context: ClientScheduleContext) => string;
    selectedDraft: ClientDraft | null;
    draftUnavailable: boolean;
    onAdd?: () => void;
    onPreview: (draft: ClientDraft) => void;
}) {
    const schedule = useRef<HTMLElement>(null);
    const pageScroll = useRef(0);
    const navigation = {
        preserveState: true,
        preserveScroll: true,
        onBefore: () => {
            const section = schedule.current;
            if (!section) return;

            // Keep enough room for the current position even on an empty day.
            const top = Math.max(0, section.getBoundingClientRect().top);
            section.style.minHeight =
                Math.max(0, window.innerHeight - top) + 'px';
            pageScroll.current = window.scrollY;
        },
        onSuccess: () => {
            requestAnimationFrame(() => {
                if (!schedule.current) return;
                window.scrollTo({
                    top: pageScroll.current,
                    behavior: 'instant',
                });
            });
        },
    };
    const isMobile = useIsMobile();
    const layout = agenda.layout ?? 'schedule';
    const weekly = layout === 'schedule' && agenda.view === 'week';
    const mobileMonth =
        isMobile && layout === 'schedule' && agenda.view === 'month';
    const canSchedule = active && !readOnly;
    const period = agenda.view;
    const context = {
        date: agenda.date,
        view: agenda.view,
        layout: agenda.layout,
    };
    const href = (target: ClientScheduleContext, keepDraft = true) =>
        hrefForDate?.(target) ??
        clientScheduleHref(
            clientId,
            target,
            keepDraft ? selectedDraft?.id : undefined,
        );

    usePoll(
        10000,
        {
            only: ['agenda', 'selectedDraft', 'draftUnavailable'],
        },
        { autoStart: !readOnly },
    );

    function changeLayout(next: ClientScheduleLayout) {
        if (layout === next) return;

        router.get(
            href({
                ...context,
                layout: next,
                view: isMobile && next === 'list' ? 'week' : agenda.view,
            }),
            {},
            navigation,
        );
    }

    function changeDate(date: string) {
        const view = isMobile && layout === 'list' ? 'week' : agenda.view;
        if (date === agenda.date && view === agenda.view) return;

        router.get(href({ ...context, date, view }), {}, navigation);
    }

    return (
        <section
            ref={schedule}
            aria-label="Client schedule"
            className="@container/week grid min-w-0 content-start gap-4"
        >
            <header className="@container flex min-w-0 flex-wrap items-center justify-between gap-2 rounded-lg border bg-card p-2 sm:gap-3 sm:p-4">
                {!isMobile && (
                    <div
                        className={
                            weekly
                                ? 'hidden min-w-0 flex-wrap items-center gap-2 @min-[50rem]/week:flex'
                                : 'flex min-w-0 flex-wrap items-center gap-2'
                        }
                    >
                        {(
                            [
                                {
                                    date: agenda.previous,
                                    label: 'Previous ' + period,
                                    Icon: ChevronLeft,
                                },
                                {
                                    date: agenda.next,
                                    label: 'Next ' + period,
                                    Icon: ChevronRight,
                                },
                            ] as const
                        ).map(({ date, label, Icon }) => (
                            <Button
                                key={label}
                                asChild
                                variant="outline"
                                size="icon"
                            >
                                <Link
                                    {...navigation}
                                    href={href({ ...context, date })}
                                    aria-label={label}
                                >
                                    <Icon aria-hidden="true" />
                                </Link>
                            </Button>
                        ))}
                        <Button asChild variant="outline">
                            <Link
                                {...navigation}
                                href={href({ ...context, date: agenda.today })}
                            >
                                Today
                            </Link>
                        </Button>
                        <h2 className="mx-1 text-base font-semibold">
                            {agenda.label}
                        </h2>
                    </div>
                )}
                <div className="flex min-w-0 flex-wrap items-center gap-2 max-[821px]:w-full max-[821px]:justify-between">
                    <div
                        role="group"
                        aria-label="Schedule view"
                        className="flex gap-1 rounded-md bg-muted p-1"
                    >
                        {layouts.map(({ value, label, Icon }) => (
                            <Button
                                key={value}
                                type="button"
                                size="sm"
                                variant={layout === value ? 'outline' : 'ghost'}
                                aria-pressed={layout === value}
                                onClick={() => changeLayout(value)}
                            >
                                <Icon
                                    aria-hidden="true"
                                    className="@max-[17rem]:hidden"
                                />{' '}
                                {label}
                            </Button>
                        ))}
                    </div>
                    {!isMobile && (
                        <div
                            role="group"
                            aria-label="Schedule period"
                            className="flex gap-1 rounded-md bg-muted p-1"
                        >
                            {(['week', 'month'] as const).map((view) => (
                                <Button
                                    key={view}
                                    asChild
                                    size="sm"
                                    variant={
                                        agenda.view === view
                                            ? 'outline'
                                            : 'ghost'
                                    }
                                >
                                    <Link
                                        {...navigation}
                                        href={href({ ...context, view })}
                                        aria-current={
                                            agenda.view === view
                                                ? 'true'
                                                : undefined
                                        }
                                    >
                                        {view === 'week' ? 'Week' : 'Month'}
                                    </Link>
                                </Button>
                            ))}
                        </div>
                    )}
                    {!readOnly && (
                        <ClientScheduleActions
                            key={clientId}
                            clientId={clientId}
                            clientName={clientName}
                            canShare={canShareSchedule}
                            context={{ ...context, layout }}
                            onAdd={canSchedule ? onAdd : undefined}
                        />
                    )}
                </div>
            </header>

            {draftUnavailable && (
                <p
                    role="status"
                    className="rounded-md border bg-muted p-3 text-sm"
                >
                    This content can no longer be rescheduled.
                </p>
            )}
            {canSchedule && selectedDraft && (
                <div className="@container min-w-0">
                    <ClientContentCard
                        variant="content"
                        item={selectedDraft}
                        connection={connection}
                        onPreview={() => onPreview(selectedDraft)}
                        header={
                            <div className="flex min-w-0 flex-wrap items-center justify-between gap-2">
                                <p className="min-w-0 text-sm wrap-anywhere">
                                    Open details to edit the publishing time for{' '}
                                    <strong>
                                        {contentLabel(selectedDraft)}
                                    </strong>
                                    .
                                </p>
                                <Button asChild size="sm" variant="ghost">
                                    <Link
                                        {...navigation}
                                        href={href(context, false)}
                                    >
                                        Cancel selection
                                    </Link>
                                </Button>
                            </div>
                        }
                    />
                </div>
            )}

            {((isMobile && layout === 'list') || weekly) && (
                <div
                    className={
                        weekly ? 'min-w-0 @min-[50rem]/week:hidden' : 'min-w-0'
                    }
                >
                    <ClientMobileAgendaNavigation
                        days={agenda.days}
                        date={agenda.date}
                        today={agenda.today}
                        onDateChange={changeDate}
                    />
                </div>
            )}
            {mobileMonth && (
                <ClientMobileScheduleCalendar
                    agenda={agenda}
                    onDateChange={changeDate}
                />
            )}

            {mobileMonth || layout === 'list' ? (
                <ClientAgendaList
                    agenda={agenda}
                    selectedDateOnly={isMobile}
                    connection={connection}
                    readOnly={readOnly}
                    onPreview={onPreview}
                />
            ) : (
                <ClientScheduleCalendar
                    agenda={agenda}
                    connection={connection}
                    readOnly={readOnly}
                    onDateChange={changeDate}
                    onPreview={onPreview}
                />
            )}
        </section>
    );
}
