import { usePage } from '@inertiajs/react';
import { X } from 'lucide-react';
import { ClientAccountAvatars } from '@/components/client-account-avatars';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useIsMobile } from '@/hooks/use-mobile';
import type { User } from '@/types';
import type { ClientSummary } from '@/types/client-content';

type Props = {
    user: Pick<User, 'name' | 'role'> & {
        assigned_clients: Pick<ClientSummary, 'id' | 'name'>[];
    };
    onClose: () => void;
};

export function UserClientAssignments({ user, onClose }: Props) {
    const mobile = useIsMobile();
    const Header = mobile ? SheetHeader : CardHeader;
    const Title = mobile ? SheetTitle : 'h2';
    const Description = mobile ? SheetDescription : 'p';

    const content = (
        <>
            <Header className="relative shrink-0 gap-1 border-b p-4 pr-12 text-left">
                <Title className="font-semibold">Client Assignments</Title>
                <Description className="text-sm wrap-anywhere text-muted-foreground">
                    {user.name}
                </Description>
                {!mobile && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="absolute top-2.5 right-2.5 size-8 text-muted-foreground"
                        aria-label="Close client assignments"
                        onClick={onClose}
                    >
                        <X aria-hidden="true" />
                    </Button>
                )}
            </Header>
            <CardContent className="min-h-0 min-w-0 overflow-y-auto overscroll-contain p-4 text-sm">
                <AssignmentList user={user} />
            </CardContent>
        </>
    );

    if (mobile) {
        return (
            <Sheet
                open
                onOpenChange={(open) => {
                    if (!open) onClose();
                }}
            >
                <SheetContent
                    side="right"
                    className="w-[min(92vw,24rem)] gap-0 bg-card text-card-foreground"
                >
                    {content}
                </SheetContent>
            </Sheet>
        );
    }

    return (
        <Card
            role="region"
            aria-label="Client Assignments"
            className="sticky top-4 max-h-[calc(100dvh-4rem)] min-w-0 gap-0 rounded-lg py-0 shadow-none"
        >
            {content}
        </Card>
    );
}

function AssignmentList({ user }: Pick<Props, 'user'>) {
    const { sidebarClients } = usePage().props;
    if (user.role === 'admin') {
        return <p className="text-muted-foreground">Semua klien</p>;
    }
    if (!user.assigned_clients.length) {
        return (
            <p className="text-muted-foreground">
                Belum ada klien yang ditetapkan.
            </p>
        );
    }

    const connections = new Map(
        sidebarClients.map((client) => [client.id, client.meta_connection]),
    );

    return (
        <ul className="grid min-w-0 divide-y">
            {user.assigned_clients.map((client) => (
                <li
                    key={client.id}
                    className="flex min-w-0 items-center gap-3 py-3 first:pt-0 last:pb-0"
                >
                    <ClientAccountAvatars
                        clientId={client.id}
                        clientName={client.name}
                        connection={connections.get(client.id) ?? null}
                    />
                    <span className="min-w-0 font-medium wrap-anywhere">
                        {client.name}
                    </span>
                </li>
            ))}
        </ul>
    );
}
