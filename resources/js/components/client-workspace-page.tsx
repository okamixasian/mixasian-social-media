import type { ReactNode } from 'react';
import { ClientAccountAvatars } from '@/components/client-account-avatars';
import { WorkspacePage } from '@/components/workspace-page';
import type { ClientSummary, MetaSummary } from '@/types/client-content';

type Props = {
    client: ClientSummary;
    connection: MetaSummary | null;
    title?: string;
    action?: ReactNode;
    children: ReactNode;
};

export function ClientWorkspacePage({
    client,
    connection,
    title,
    action,
    children,
}: Props) {
    return (
        <WorkspacePage
            title={title ?? client.name}
            subtitle={title ? client.name : undefined}
            leading={
                <ClientAccountAvatars
                    clientId={client.id}
                    clientName={client.name}
                    connection={connection}
                />
            }
            action={action}
        >
            {children}
        </WorkspacePage>
    );
}
