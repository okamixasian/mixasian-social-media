import { Form } from '@inertiajs/react';
import { Link2, RefreshCw, Unlink } from 'lucide-react';
import type { ReactNode } from 'react';
import { ClientMetaAccounts } from '@/components/client-meta-accounts';
import { ClientMetaPairPicker } from '@/components/client-meta-pair-picker';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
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
import type {
    MetaActionSettings,
    MetaManagement,
} from '@/types/client-content';

type Props = { client: { id: number; name: string } } & (
    | (MetaManagement & { tab: 'meta' })
    | (MetaActionSettings & { tab: 'detail' | 'settings' })
);

function MetaActionRow({
    title,
    description,
    children,
}: {
    title: string;
    description: string;
    children: ReactNode;
}) {
    return (
        <div className="flex min-w-0 flex-col items-start gap-3 py-4 first:pt-0 last:pb-0 md:flex-row md:items-center md:justify-between">
            <div className="grid min-w-0 gap-1">
                <h3 className="font-medium">{title}</h3>
                <p className="text-sm text-muted-foreground">{description}</p>
            </div>
            {children}
        </div>
    );
}

export function DisconnectMeta({
    client,
    tab,
}: {
    client: Props['client'];
    tab: 'meta' | 'settings';
}) {
    const settings = tab === 'settings';
    const options = settings ? { query: { return_tab: tab } } : undefined;

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant={settings ? 'destructive' : 'outline'}
                    className={settings ? 'shrink-0' : undefined}
                >
                    <Unlink /> Putuskan
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Putuskan akun Meta</DialogTitle>
                    <DialogDescription className="wrap-anywhere">
                        Hapus Halaman Facebook dan akun Instagram ini dari{' '}
                        {client.name} di Mixasian?
                    </DialogDescription>
                </DialogHeader>
                <Form {...destroy.form(client.id, options)}>
                    {({ processing }) => (
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Batal
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={processing}
                            >
                                Putuskan
                            </Button>
                        </DialogFooter>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export function ClientMetaManagement(props: Props) {
    const { client, configured, choices, tab } = props;
    const settings = tab === 'settings';
    const connected = settings || (tab === 'meta' && !!props.connection);
    const options = tab === 'meta' ? undefined : { query: { return_tab: tab } };
    const warning = !configured && (
        <p className="rounded-md border border-amber-500/30 bg-amber-500/10 p-3 text-sm text-amber-800 dark:text-amber-200">
            Atur konfigurasi Meta App terlebih dahulu untuk menghubungkan atau
            memverifikasi akun.
        </p>
    );
    const actionWidth = settings ? 'min-w-44 shrink-0' : undefined;
    const connect = (
        <Form {...start.form(client.id, options)}>
            {({ processing }) => (
                <Button
                    type="submit"
                    variant={settings ? 'outline' : 'default'}
                    className={actionWidth}
                    disabled={processing || !configured}
                >
                    <Link2 />
                    {connected || (tab === 'meta' && choices.length > 0)
                        ? 'Hubungkan ulang Meta'
                        : 'Hubungkan Meta'}
                </Button>
            )}
        </Form>
    );
    const checkToken = (
        <Form {...check.form(client.id, options)}>
            {({ processing }) => (
                <Button
                    type="submit"
                    variant="outline"
                    className={actionWidth}
                    disabled={processing || !configured}
                >
                    <RefreshCw /> Cek token
                </Button>
            )}
        </Form>
    );
    const picker = configured && choices.length > 0 && (
        <ClientMetaPairPicker
            key={client.id}
            action={store.url(client.id, options)}
            choices={choices}
            submitLabel="Simpan koneksi"
        />
    );

    if (settings) {
        return (
            <Card
                aria-labelledby="meta-connection-heading"
                className="min-w-0 gap-4 rounded-lg p-4 shadow-none sm:p-5"
            >
                <CardHeader className="px-0">
                    <h2
                        id="meta-connection-heading"
                        className="text-lg font-semibold"
                    >
                        Koneksi Meta
                    </h2>
                </CardHeader>
                {warning}
                <CardContent className="divide-y divide-border px-0">
                    <MetaActionRow
                        title="Hubungkan ulang Meta"
                        description="Hubungkan ulang akun Facebook dan Instagram klien ini."
                    >
                        {connect}
                    </MetaActionRow>
                    <MetaActionRow
                        title="Cek token"
                        description="Periksa apakah koneksi Meta saat ini masih valid."
                    >
                        {checkToken}
                    </MetaActionRow>
                    <MetaActionRow
                        title="Putuskan koneksi"
                        description="Hapus koneksi Halaman Facebook dan Instagram dari klien ini."
                    >
                        <DisconnectMeta client={client} tab="settings" />
                    </MetaActionRow>
                </CardContent>
                {picker}
            </Card>
        );
    }

    const actions = (
        <div className="grid gap-4">
            {warning}
            <div className="flex flex-wrap items-center gap-2">
                {connect}
                {connected && checkToken}
                {connected && <DisconnectMeta client={client} tab="meta" />}
            </div>
        </div>
    );

    return (
        <div className="grid min-w-0 gap-4">
            {tab === 'meta' ? (
                <ClientMetaAccounts
                    connection={props.connection}
                    emptyMessage="Pilih Halaman Facebook dan akun Instagram Business yang terhubung."
                >
                    <div className="mt-4">{actions}</div>
                </ClientMetaAccounts>
            ) : (
                actions
            )}
            {picker}
        </div>
    );
}
