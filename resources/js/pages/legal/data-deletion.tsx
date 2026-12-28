import { Head, Link, usePage } from '@inertiajs/react';

const LAST_UPDATED = 'December 28, 2026';

export default function DataDeletion() {
    const appName =
        usePage<{ name?: string }>().props.name || 'Mixasian Social Media';

    return (
        <>
            <Head title="User Data Deletion Instructions" />

            <header className="space-y-2 border-b pb-6">
                <p className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                    Legal
                </p>
                <h1 className="text-3xl font-bold tracking-tight">
                    User Data Deletion Instructions
                </h1>
                <p className="text-sm text-muted-foreground">
                    Last updated: {LAST_UPDATED}
                </p>
            </header>

            <div className="space-y-6 text-sm leading-7 text-foreground/90">
                <p>
                    {appName} respects your privacy and provides several ways to
                    revoke Meta access and delete your data from our platform.
                    Please follow any of the options below.
                </p>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        Option 1: Disconnect Meta Accounts in {appName}
                    </h2>
                    <ol className="list-decimal space-y-1.5 pl-6">
                        <li>Sign in to your {appName} workspace.</li>
                        <li>
                            Open <strong>Client Account</strong> and select the
                            client workspace you want to disconnect.
                        </li>
                        <li>
                            Go to the <strong>Manage Meta</strong> tab.
                        </li>
                        <li>
                            Click <strong>Disconnect</strong> and confirm.
                        </li>
                    </ol>
                    <p className="text-muted-foreground">
                        This immediately removes the stored Facebook Page and
                        Instagram Business connection, along with the associated
                        Meta access tokens, from {appName}.
                    </p>
                </section>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        Option 2: Delete Client Content &amp; Media
                    </h2>
                    <ol className="list-decimal space-y-1.5 pl-6">
                        <li>
                            Open the client workspace and go to the{' '}
                            <strong>Detail Account</strong> tab.
                        </li>
                        <li>
                            Scroll to the <strong>Danger Zone</strong> section
                            and click <strong>Clear All Content</strong>.
                        </li>
                        <li>
                            Type the client name to confirm and click delete.
                        </li>
                    </ol>
                    <p className="text-muted-foreground">
                        This permanently removes drafts, scheduled content,
                        uploaded media files, publication history, and related
                        insights stored in {appName}. Posts that were already
                        published remain managed directly on Facebook or
                        Instagram.
                    </p>
                </section>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        Option 3: Revoke Access Directly from Facebook
                    </h2>
                    <ol className="list-decimal space-y-1.5 pl-6">
                        <li>
                            Go to your Facebook account{' '}
                            <strong>Settings &amp; Privacy</strong> &rarr;{' '}
                            <strong>Settings</strong>.
                        </li>
                        <li>
                            Open <strong>Business Integrations</strong> (or{' '}
                            <strong>Apps and Websites</strong>).
                        </li>
                        <li>
                            Find <strong>{appName}</strong> in the list of
                            connected apps.
                        </li>
                        <li>
                            Click <strong>Remove</strong> and confirm to revoke
                            all permissions granted to the app.
                        </li>
                    </ol>
                </section>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        Option 4: Request Full Account Deletion
                    </h2>
                    <p>
                        If you would like your {appName} user account or any
                        remaining workspace records completely deleted, please
                        contact your workspace administrator or reach out via
                        the contact email listed in the application&apos;s Meta
                        App settings. Please include the email address
                        associated with your account and the name of the
                        connected Facebook Page or Instagram account so we can
                        locate and delete the records promptly.
                    </p>
                </section>

                <section className="space-y-2 rounded-lg border bg-muted/40 p-4">
                    <h2 className="text-base font-semibold text-foreground">
                        Related Documents
                    </h2>
                    <p>
                        For more details about what information we collect and
                        how it is protected, please review our{' '}
                        <Link
                            href="/privacy-policy"
                            className="font-medium text-primary underline underline-offset-4"
                        >
                            Privacy Policy
                        </Link>{' '}
                        and{' '}
                        <Link
                            href="/terms-of-service"
                            className="font-medium text-primary underline underline-offset-4"
                        >
                            Terms of Service
                        </Link>
                        .
                    </p>
                </section>
            </div>
        </>
    );
}
