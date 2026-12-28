import { Head, Link, usePage } from '@inertiajs/react';

const LAST_UPDATED = 'December 28, 2026';

export default function PrivacyPolicy() {
    const appName =
        usePage<{ name?: string }>().props.name || 'Mixasian Social Media';

    return (
        <>
            <Head title="Privacy Policy" />

            <header className="space-y-2 border-b pb-6">
                <p className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                    Legal
                </p>
                <h1 className="text-3xl font-bold tracking-tight">
                    Privacy Policy
                </h1>
                <p className="text-sm text-muted-foreground">
                    Last updated: {LAST_UPDATED}
                </p>
            </header>

            <div className="space-y-6 text-sm leading-7 text-foreground/90">
                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        1. Introduction
                    </h2>
                    <p>
                        {appName} (&ldquo;we&rdquo;, &ldquo;our&rdquo;, or
                        &ldquo;the Service&rdquo;) is a social media content
                        scheduling and publishing platform. This Privacy Policy
                        explains how we collect, use, store, and protect
                        information when you use the Service, including when you
                        connect your Facebook Page and Instagram Business
                        account through Meta&apos;s Facebook Login for Business.
                    </p>
                </section>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        2. Information We Collect
                    </h2>
                    <ul className="list-disc space-y-1.5 pl-6">
                        <li>
                            <strong>Account information:</strong> Name, email
                            address, and authentication credentials for
                            authorized workspace users.
                        </li>
                        <li>
                            <strong>Meta account metadata:</strong> Connected
                            Facebook Page ID and name, linked Instagram Business
                            account ID and username, and profile picture URLs
                            fetched from Meta Graph API.
                        </li>
                        <li>
                            <strong>Authorization tokens:</strong> Encrypted
                            Meta access tokens required to publish content and
                            retrieve post insights on your behalf.
                        </li>
                        <li>
                            <strong>Content you upload:</strong> Draft titles,
                            captions, link labels, images, videos, cover images,
                            audio files, publishing schedules, and publication
                            logs.
                        </li>
                        <li>
                            <strong>Basic insights:</strong> Post-level
                            performance metrics (such as reach, views, and
                            interactions) retrieved from Meta Graph API for
                            posts managed in the Service.
                        </li>
                    </ul>
                </section>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        3. Meta Permissions We Request
                    </h2>
                    <p>
                        When connecting a client account to Meta, we only
                        request the permissions needed to provide scheduling and
                        publishing features:
                    </p>
                    <ul className="list-disc space-y-1.5 pl-6">
                        <li>
                            <code>pages_show_list</code> &mdash; List the
                            Facebook Pages you manage so you can choose which
                            Page to connect.
                        </li>
                        <li>
                            <code>pages_read_engagement</code> &mdash; Read
                            basic Page metadata and engagement metrics for
                            published content.
                        </li>
                        <li>
                            <code>pages_manage_posts</code> &mdash; Publish
                            scheduled posts, photos, videos, and stories to your
                            selected Facebook Page.
                        </li>
                        <li>
                            <code>instagram_basic</code> &mdash; Read the
                            Instagram Business account linked to your Facebook
                            Page and its basic profile information.
                        </li>
                        <li>
                            <code>instagram_content_publish</code> &mdash;
                            Publish scheduled Feed posts, Reels, and Stories to
                            your connected Instagram Business account.
                        </li>
                    </ul>
                </section>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        4. How We Use Information
                    </h2>
                    <ul className="list-disc space-y-1.5 pl-6">
                        <li>
                            To authenticate authorized users and manage client
                            workspaces.
                        </li>
                        <li>
                            To connect, verify, and maintain your chosen
                            Facebook Page and Instagram Business account.
                        </li>
                        <li>
                            To schedule, render, and publish content that you
                            explicitly approve for publishing.
                        </li>
                        <li>
                            To display upload activity logs, publishing status,
                            and post insights inside your workspace.
                        </li>
                        <li>
                            To maintain security, prevent abuse, and diagnose
                            technical issues.
                        </li>
                    </ul>
                    <p>
                        We do <strong>not</strong> sell, rent, or trade your
                        personal information or Meta platform data to third
                        parties or advertisers.
                    </p>
                </section>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        5. Data Storage &amp; Security
                    </h2>
                    <p>
                        We apply reasonable technical and organizational
                        safeguards to protect your data, including encrypted
                        storage for Meta access tokens, HTTPS transport
                        encryption, strict access controls per client workspace,
                        and signed short-lived URLs for media delivery during
                        publishing.
                    </p>
                </section>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        6. Data Retention &amp; Deletion
                    </h2>
                    <p>
                        We retain your data only for as long as needed to
                        operate your workspace and fulfill your scheduled
                        publishing requests. You can disconnect your Meta
                        account, delete individual drafts, or clear all content
                        for a client workspace at any time. For step-by-step
                        instructions, please see our{' '}
                        <Link
                            href="/data-deletion"
                            className="font-medium text-primary underline underline-offset-4"
                        >
                            User Data Deletion Instructions
                        </Link>
                        .
                    </p>
                </section>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        7. Contact
                    </h2>
                    <p>
                        If you have questions about this Privacy Policy or how
                        your data is handled, please contact your workspace
                        administrator or the support contact listed in the
                        application&apos;s Meta App settings.
                    </p>
                </section>
            </div>
        </>
    );
}
