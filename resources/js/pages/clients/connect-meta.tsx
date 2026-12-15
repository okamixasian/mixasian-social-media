import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { ClientMetaPairPicker } from '@/components/client-meta-pair-picker';
import { Button } from '@/components/ui/button';
import { WorkspacePage } from '@/components/workspace-page';
import { index } from '@/routes/clients';
import { store } from '@/routes/clients/meta/add';
import type { MetaPairChoice } from '@/types/client-content';

export default function ConnectMeta({
    choices,
}: {
    choices: MetaPairChoice[];
}) {
    return (
        <WorkspacePage
            title="Connect Meta"
            action={
                <Button asChild variant="ghost">
                    <Link href={index()}>
                        <ArrowLeft /> Client Account
                    </Link>
                </Button>
            }
        >
            <ClientMetaPairPicker
                action={store.url()}
                choices={choices}
                submitLabel="Connect and add account"
            />
        </WorkspacePage>
    );
}

ConnectMeta.layout = { showDesktopHeader: false };
