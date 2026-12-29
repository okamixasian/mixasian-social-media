import { WorkspacePage } from '@/components/workspace-page';

export default function Home() {
    return (
        <WorkspacePage title="Home">
            <p className="text-sm text-muted-foreground">
                Pilih akun di sidebar untuk memulai.
            </p>
        </WorkspacePage>
    );
}

Home.layout = { showDesktopHeader: false };
