import { Link, router, usePoll } from '@inertiajs/react';
import {
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    List,
    Plus,
} from 'lucide-react';
import { useEffect, useRef } from 'react';
import { ClientAgendaList } from '@/components/client-agenda-list';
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
    DraftChoice,
    MetaSummary,
} from '@/types/client-content';

const layouts = [
    { value: 'list', label: 'List', Icon: List },
    { value: 'schedule', label: 'Schedule', Icon: CalendarDays },
] as const;

export function ClientAgendaView({
    clientId,
    agenda,
    connection,
    active,
    readOnly = false,
    hrefForDate,
    selectedDraft,
    draftUnavailable,
    hasUnscheduledDrafts,
    onAdd,
    onChoose,
    onPreview,
}: {
    clientId: number;
    agenda: ClientAgenda;
    connection: MetaSummary | null;
    active: boolean;
    readOnly?: boolean;
    hrefForDate?: (context: ClientScheduleContext) => string;
    selectedDraft: DraftChoice | null;
    draftUnavailable: boolean;
    hasUnscheduledDrafts: boolean;
    onAdd: (slot: string | null) => void;
    onChoose: (slot: string) => void;
    onPreview: (draft: ClientDraft) => void;
}) {
    const schedule = useRef<HTMLElement>(null);
    const weekScroll = useRef(0);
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
            const timeline = section.querySelector('[data-week-timeline]');
            if (timeline) weekScroll.current = timeline.scrollTop;
        },
        onSuccess: () => {
            requestAnimationFrame(() => {
                if (!schedule.current) return;
                const timeline = schedule.current.querySelector(
                    '[data-week-timeline]',
                );
                if (timeline) timeline.scrollTop = weekScroll.current;
                window.scrollTo({
                    top: pageScroll.current,
                    behavior: 'instant',
                });
            });
        },
    };
    const isMobile = useIsMobile();
    const layout = agenda.layout ?? (isMobile ? 'list' : 'schedule');
    const canSchedule = active && !readOnly;
    const choosingDraft = selectedDraft !== null || hasUnscheduledDrafts;
    const period = agenda.view === 'month' ? 'Bulan' : 'Minggu';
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
    const mobileView = layout === 'schedule' ? 'month' : 'week';
    const needsMonth =
        isMobile && layout === 'schedule' && agenda.view !== 'month';
    const monthHref = needsMonth ? href({ ...context, view: 'month' }) : null;

    useEffect(() => {
        if (monthHref) {
            router.get(
                monthHref,
                {},
                { replace: true, preserveState: true, preserveScroll: true },
            );
        }
    }, [monthHref]);

    const hasActivePublication =
        !readOnly &&
        agenda.days.some((day) =>
            day.slots.some(
                ({ content }) =>
                    content?.status === 'scheduled' ||
                    content?.status === 'publishing',
            ),
        );
    const { start, stop } = usePoll(
        15000,
        {
            only: [
                'agenda',
                'selectedDraft',
                'draftUnavailable',
                'unscheduledDrafts',
            ],
        },
        { autoStart: false },
    );

    useEffect(() => {
        if (hasActivePublication) {
            start();
        } else {
            stop();
        }
    }, [hasActivePublication, start, stop]);

    function changeLayout(next: ClientScheduleLayout) {
        if (layout === next) return;

        router.get(
            href({
                ...context,
                layout: next,
                view: isMobile
                    ? next === 'schedule'
                        ? 'month'
                        : 'week'
                    : agenda.view,
            }),
            {},
            navigation,
        );
    }

    function changeDate(date: string) {
        const view = isMobile ? mobileView : agenda.view;
        if (date === agenda.date && view === agenda.view) return;

        router.get(href({ ...context, date, view }), {}, navigation);
    }

    function activateSlot(slot: string) {
        if (!canSchedule) return;
        if (choosingDraft) {
            onChoose(slot);
        } else {
            onAdd(slot);
        }
    }

    return (
        <section
            ref={schedule}
            aria-label="Jadwal klien"
            className="grid min-w-0 content-start gap-4"
        >
            <header className="flex min-w-0 flex-wrap items-center justify-between gap-2 rounded-lg border bg-card p-2 sm:gap-3 sm:p-4">
                {!isMobile && (
                    <div className="flex min-w-0 flex-wrap items-center gap-2">
                        {(
                            [
                                {
                                    date: agenda.previous,
                                    label: period + ' sebelumnya',
                                    Icon: ChevronLeft,
                                },
                                {
                                    date: agenda.next,
                                    label: period + ' berikutnya',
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
                                Hari Ini
                            </Link>
                        </Button>
                        <h2 className="mx-1 text-base font-semibold">
                            {agenda.label}
                        </h2>
                    </div>
                )}
                <div className="flex min-w-0 flex-wrap items-center gap-2">
                    <div
                        role="group"
                        aria-label="Pilihan tampilan jadwal"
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
                                <Icon aria-hidden="true" /> {label}
                            </Button>
                        ))}
                    </div>
                    {!isMobile && (
                        <div
                            role="group"
                            aria-label="Periode jadwal"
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
                                        {view === 'week' ? 'Minggu' : 'Bulan'}
                                    </Link>
                                </Button>
                            ))}
                        </div>
                    )}
                    {canSchedule && !selectedDraft && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => onAdd(null)}
                        >
                            <Plus aria-hidden="true" /> Tambah konten
                        </Button>
                    )}
                </div>
            </header>

            {draftUnavailable && (
                <p
                    role="status"
                    className="rounded-md border bg-muted p-3 text-sm"
                >
                    Konten ini sudah tidak bisa dijadwalkan ulang.
                </p>
            )}
            {canSchedule && selectedDraft && (
                <div className="flex min-w-0 flex-wrap items-center justify-between gap-2 rounded-md border border-ring/40 bg-primary/10 p-3">
                    <p className="min-w-0 text-sm wrap-anywhere">
                        Pilih slot tersedia untuk{' '}
                        <strong>{selectedDraft.title}</strong>.
                    </p>
                    <Button asChild size="sm" variant="ghost">
                        <Link {...navigation} href={href(context, false)}>
                            Batal memilih
                        </Link>
                    </Button>
                </div>
            )}

            {isMobile && layout === 'list' && (
                <ClientMobileAgendaNavigation
                    days={agenda.days}
                    date={agenda.date}
                    today={agenda.today}
                    onDateChange={changeDate}
                />
            )}
            {isMobile &&
                layout === 'schedule' &&
                (needsMonth ? (
                    <p
                        role="status"
                        className="rounded-lg border bg-card p-3 text-sm text-muted-foreground"
                    >
                        Memuat kalender bulanan…
                    </p>
                ) : (
                    <ClientMobileScheduleCalendar
                        agenda={agenda}
                        onDateChange={changeDate}
                    />
                ))}

            {isMobile || layout === 'list' ? (
                <ClientAgendaList
                    agenda={agenda}
                    selectedDateOnly={isMobile}
                    connection={connection}
                    canSchedule={canSchedule}
                    choosingDraft={choosingDraft}
                    readOnly={readOnly}
                    onSlot={activateSlot}
                    onPreview={onPreview}
                />
            ) : (
                <ClientScheduleCalendar
                    agenda={agenda}
                    connection={connection}
                    canSchedule={canSchedule}
                    choosingDraft={choosingDraft}
                    readOnly={readOnly}
                    onDateChange={changeDate}
                    onSlot={activateSlot}
                    onPreview={onPreview}
                />
            )}
        </section>
    );
}
