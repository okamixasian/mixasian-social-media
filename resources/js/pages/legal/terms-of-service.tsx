import { Head, Link, usePage } from '@inertiajs/react';

const LAST_UPDATED = 'December 28, 2026';

export default function TermsOfService() {
    const appName =
        usePage<{ name?: string }>().props.name || 'Mixasian Social Media';

    return (
        <>
            <Head title="Terms of Service" />

            <header className="space-y-2 border-b pb-6">
                <p className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                    Legal
                </p>
                <h1 className="text-3xl font-bold tracking-tight">
                    Terms of Service
                </h1>
                <p className="text-sm text-muted-foreground">
                    Last updated: {LAST_UPDATED}
                </p>
            </header>

            <div className="space-y-6 text-sm leading-7 text-foreground/90">
                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        1. Acceptance of Terms
                    </h2>
                    <p>
                        By accessing or using {appName} (&ldquo;the
                        Service&rdquo;), you agree to be bound by these Terms of
                        Service and our{' '}
                        <Link
                            href="/privacy-policy"
                            className="font-medium text-primary underline underline-offset-4"
                        >
                            Privacy Policy
                        </Link>
                        . If you do not agree to these terms, do not use the
                        Service.
                    </p>
                </section>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        2. Authorized Use
                    </h2>
                    <p>
                        You must be an authorized user of a workspace to access
                        the Service. You are responsible for keeping your login
                        credentials confidential and for all activities carried
                        out under your account.
                    </p>
                </section>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        3. Meta Platform Integration
                    </h2>
                    <p>
                        When connecting a Facebook Page or Instagram Business
                        account, you represent that you have the authority to
                        manage and publish content to those accounts. Your use
                        of the Service with Meta platforms must comply with
                        Meta&apos;s Platform Terms, Community Standards, and
                        Instagram Terms of Use.
                    </p>
                </section>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        4. User Content &amp; Responsibilities
                    </h2>
                    <ul className="list-disc space-y-1.5 pl-6">
                        <li>
                            You retain ownership of the captions, images,
                            videos, and audio files you upload to the Service.
                        </li>
                        <li>
                            You confirm that you have all necessary rights,
                            licenses, and permissions for any media and music
                            scheduled through the Service.
                        </li>
                        <li>
                            You must not upload or publish unlawful, infringing,
                            misleading, or abusive content.
                        </li>
                    </ul>
                </section>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        5. Service Availability
                    </h2>
                    <p>
                        We strive to keep the Service reliable, including
                        automated scheduling and publishing. However, delivery
                        depends on third-party platforms such as Meta Graph API
                        and cloud storage providers. Temporary delays, API rate
                        limits, expired tokens, or platform outages may affect
                        scheduled publications.
                    </p>
                </section>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        6. Termination &amp; Disconnection
                    </h2>
                    <p>
                        You may stop using the Service or disconnect your Meta
                        accounts at any time. We may suspend or terminate access
                        if these Terms are violated or if required to comply
                        with applicable laws or Meta platform policies. See our{' '}
                        <Link
                            href="/data-deletion"
                            className="font-medium text-primary underline underline-offset-4"
                        >
                            Data Deletion Instructions
                        </Link>{' '}
                        to remove stored data.
                    </p>
                </section>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        7. Limitation of Liability
                    </h2>
                    <p>
                        To the maximum extent permitted by law, {appName} is
                        provided &ldquo;as is&rdquo; without warranties of any
                        kind. We are not liable for indirect, incidental, or
                        consequential damages resulting from your use of the
                        Service or third-party platform changes.
                    </p>
                </section>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        8. Changes to These Terms
                    </h2>
                    <p>
                        We may update these Terms from time to time. The updated
                        version will be posted on this page with a revised
                        &ldquo;Last updated&rdquo; date.
                    </p>
                </section>
            </div>
        </>
    );
}
