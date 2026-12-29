import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { ClientAgendaView } from '@/components/client-agenda';
import { ClientContentDetails } from '@/components/client-content-details';
import { useIsMobile } from '@/hooks/use-mobile';
import { show } from '@/routes/schedule/shared';
import type {
    ClientAgenda,
    ClientDraft,
    ClientSummary,
} from '@/types/client-content';

export default function SharedSchedule({
    client,
    token,
    agenda,
}: {
    client: Pick<ClientSummary, 'id' | 'name'>;
    token: string;
    agenda: ClientAgenda;
}) {
    const [preview, setPreview] = useState<ClientDraft | null>(null);
    const isMobile = useIsMobile();

    return (
        <main className="mx-auto grid w-full max-w-screen-2xl gap-5 p-3 md:p-8">
            <Head title={client.name + ' · Jadwal'} />
            <header className="min-w-0">
                <h1 className="text-2xl font-semibold wrap-anywhere">
                    {client.name}
                </h1>
                <p className="text-sm text-muted-foreground">
                    Jadwal · Hanya baca · WITA
                </p>
            </header>
            <ClientAgendaView
                clientId={client.id}
                clientName={client.name}
                agenda={agenda}
                connection={null}
                active={false}
                readOnly
                selectedDraft={null}
                draftUnavailable={false}
                hrefForDate={(context) =>
                    show.url(
                        { client: client.id, token },
                        { query: { ...context } },
                    )
                }
                onPreview={setPreview}
            />
            {preview && (
                <ClientContentDetails
                    clientId={client.id}
                    connection={null}
                    item={preview}
                    readOnly
                    bottomSheet={isMobile}
                    onClose={() => setPreview(null)}
                />
            )}
        </main>
    );
}
