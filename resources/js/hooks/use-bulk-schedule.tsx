import type { PendingVisit } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { useEffect, useState, useRef } from 'react';
import { DiscardDialog } from '@/components/bulk-schedule-item';
export function useLeaveConfirmation(
    dirty: boolean,
    busy: boolean,
    submitUrl: string,
    draftUrl: string,
) {
    const [pending, setPending] = useState<PendingVisit | null>(null);
    const resuming = useRef(false);
    useEffect(() => {
        if (!dirty) return;
        function unload(event: BeforeUnloadEvent) {
            event.preventDefault();
            event.returnValue = true;
        }
        window.addEventListener('beforeunload', unload);
        const off = router.on('before', ({ detail: { visit } }) => {
            if (
                resuming.current ||
                visit.prefetch ||
                (visit.method === 'post' &&
                    [submitUrl, draftUrl].some(
                        (url) =>
                            visit.url.href === new URL(url, location.href).href,
                    )) ||
                (visit.method === 'get' &&
                    visit.async &&
                    visit.preserveState &&
                    visit.url.href === location.href)
            )
                return;
            if (!busy) setPending(visit);
            return false;
        });
        return () => {
            off();
            window.removeEventListener('beforeunload', unload);
        };
    }, [dirty, busy, submitUrl, draftUrl]);
    return (
        <DiscardDialog
            open={!!pending}
            onCancel={() => setPending(null)}
            onDiscard={() => {
                if (!pending) return;
                resuming.current = true;
                setPending(null);
                try {
                    router.visit(pending.url, pending);
                } finally {
                    resuming.current = false;
                }
            }}
        />
    );
}

export function useWitaMinute(serverTime: string) {
    const [minute, setMinute] = useState(serverTime.slice(0, 16));
    useEffect(() => {
        // Advance the server's WITA wall clock independently of the browser time zone.
        const start = Date.parse(serverTime.replace(' ', 'T') + 'Z');
        const received = Date.now();
        function tick() {
            setMinute(
                new Date(start + Date.now() - received)
                    .toISOString()
                    .slice(0, 16)
                    .replace('T', ' '),
            );
        }
        tick();
        const timer = window.setInterval(tick, 10000);
        return () => window.clearInterval(timer);
    }, [serverTime]);
    return minute;
}
