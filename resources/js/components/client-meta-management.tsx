import { Form } from '@inertiajs/react';
import { Link2, RefreshCw, Unlink } from 'lucide-react';
import { ClientMetaAccounts } from '@/components/client-meta-accounts';
import { ClientMetaPairPicker } from '@/components/client-meta-pair-picker';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { check, destroy, start, store } from '@/routes/clients/meta';
import type { MetaManagement } from '@/types/client-content';

export function ClientMetaManagement({
    client,
    configured,
    choices,
    connection,
}: MetaManagement & { client: { id: number; name: string } }) {
    return (
        <div className="grid gap-4">
            <ClientMetaAccounts
                connection={connection}
                emptyMessage="Select a Facebook Page and the Instagram Business account linked to it."
            >
                {!configured && (
                    <p className="mt-4 rounded-md border border-amber-500/30 bg-amber-500/10 p-3 text-sm text-amber-800 dark:text-amber-200">
                        Set up the Meta App configuration to connect or verify
                        accounts.
                    </p>
                )}

                <div className="mt-4 flex flex-wrap items-center gap-2">
                    <Form {...start.form(client.id)}>
                        {({ processing }) => (
                            <Button
                                type="submit"
                                disabled={processing || !configured}
                            >
                                <Link2 />{' '}
                                {connection || choices.length
                                    ? 'Reconnect Meta'
                                    : 'Connect Meta'}
                            </Button>
                        )}
                    </Form>
                    {connection && (
                        <>
                            <Form {...check.form(client.id)}>
                                {({ processing }) => (
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        disabled={processing || !configured}
                                    >
                                        <RefreshCw /> Check token
                                    </Button>
                                )}
                            </Form>
                            <Dialog>
                                <DialogTrigger asChild>
                                    <Button type="button" variant="outline">
                                        <Unlink /> Disconnect
                                    </Button>
                                </DialogTrigger>
                                <DialogContent>
                                    <DialogHeader>
                                        <DialogTitle>
                                            Disconnect Meta accounts
                                        </DialogTitle>
                                        <DialogDescription className="wrap-anywhere">
                                            Remove this Facebook Page and
                                            Instagram account from {client.name}{' '}
                                            in Mixasian?
                                        </DialogDescription>
                                    </DialogHeader>
                                    <Form {...destroy.form(client.id)}>
                                        {({ processing }) => (
                                            <DialogFooter>
                                                <DialogClose asChild>
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                    >
                                                        Cancel
                                                    </Button>
                                                </DialogClose>
                                                <Button
                                                    type="submit"
                                                    variant="destructive"
                                                    disabled={processing}
                                                >
                                                    Disconnect
                                                </Button>
                                            </DialogFooter>
                                        )}
                                    </Form>
                                </DialogContent>
                            </Dialog>
                        </>
                    )}
                </div>
            </ClientMetaAccounts>

            {configured && choices.length > 0 && (
                <ClientMetaPairPicker
                    action={store.url(client.id)}
                    choices={choices}
                    submitLabel="Save connection"
                />
            )}
        </div>
    );
}
