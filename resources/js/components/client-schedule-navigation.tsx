import { createContext, useCallback, useContext, useState } from 'react';
import type { PropsWithChildren } from 'react';
import { show } from '@/routes/clients';
import type { ClientScheduleContext } from '@/types/client-content';

type ClientSchedules = Partial<Record<number, ClientScheduleContext>>;
const ScheduleNavigationContext = createContext<{
    schedules: ClientSchedules;
    rememberSchedule: (id: number, context: ClientScheduleContext) => void;
}>({ schedules: {}, rememberSchedule: () => {} });

export function ClientScheduleNavigationProvider({
    children,
}: PropsWithChildren) {
    const [schedules, setSchedules] = useState<ClientSchedules>({});

    const rememberSchedule = useCallback(
        (id: number, context: ClientScheduleContext) => {
            setSchedules((current) => {
                const previous = current[id];
                if (
                    previous?.date === context.date &&
                    previous.view === context.view &&
                    previous.layout === context.layout
                ) {
                    return current;
                }

                return { ...current, [id]: context };
            });
        },
        [],
    );

    return (
        <ScheduleNavigationContext.Provider
            value={{ schedules, rememberSchedule }}
        >
            {children}
        </ScheduleNavigationContext.Provider>
    );
}

export function useClientScheduleNavigation() {
    return useContext(ScheduleNavigationContext);
}

export function clientScheduleHref(
    clientId: number,
    context?: ClientScheduleContext,
    draftId?: number,
) {
    return show.url(clientId, {
        query: { tab: 'publish', ...context, draft: draftId },
    });
}

export function scheduleReturnQuery(context?: ClientScheduleContext) {
    return context ? { from_schedule: 1, ...context } : {};
}
