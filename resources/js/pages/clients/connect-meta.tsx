import { ClientMetaPairPicker } from '@/components/client-meta-pair-picker';
import { WorkspacePage } from '@/components/workspace-page';
import { store } from '@/routes/clients/meta/add';
import type { MetaPairChoice } from '@/types/client-content';

export default function ConnectMeta({
    choices,
}: {
    choices: MetaPairChoice[];
}) {
    return (
        <WorkspacePage title="Connect Meta">
            <ClientMetaPairPicker
                action={store.url()}
                choices={choices}
                submitLabel="Connect and add account"
            />
        </WorkspacePage>
    );
}

ConnectMeta.layout = { showDesktopHeader: false };
