import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLogo from '@/components/app-logo';

const navItems = [
    { href: '/privacy-policy', label: 'Privacy Policy' },
    { href: '/terms-of-service', label: 'Terms of Service' },
    { href: '/data-deletion', label: 'Data Deletion' },
];

export default function LegalLayout({ children }: { children: ReactNode }) {
    const page = usePage<{ name?: string }>();
    const appName = page.props.name || 'Mixasian Social Media';
    const currentPath = page.url.split('?')[0];

    return (
        <div className="min-h-svh bg-background text-foreground">
            <header className="border-b bg-card">
                <div className="mx-auto flex max-w-4xl flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-6">
                    <Link
                        href="/"
                        className="flex items-center gap-2 rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <AppLogo />
                    </Link>

                    <nav
                        aria-label="Legal documents"
                        className="flex flex-wrap items-center gap-1"
                    >
                        {navItems.map((item) => {
                            const active = currentPath === item.href;

                            return (
                                <Link
                                    key={item.href}
                                    href={item.href}
                                    aria-current={active ? 'page' : undefined}
                                    className={`rounded-md px-3 py-1.5 text-sm font-medium transition-colors ${
                                        active
                                            ? 'bg-secondary text-secondary-foreground'
                                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                                    }`}
                                >
                                    {item.label}
                                </Link>
                            );
                        })}
                    </nav>
                </div>
            </header>

            <main className="mx-auto max-w-4xl px-4 py-8 sm:px-6 sm:py-12">
                <article className="space-y-8 rounded-xl border bg-card p-6 text-card-foreground shadow-xs sm:p-10">
                    {children}
                </article>
            </main>

            <footer className="border-t bg-card/50">
                <div className="mx-auto flex max-w-4xl flex-wrap items-center justify-between gap-3 px-4 py-6 text-sm text-muted-foreground sm:px-6">
                    <p>
                        © {new Date().getFullYear()} {appName}. All rights
                        reserved.
                    </p>
                    <div className="flex flex-wrap items-center gap-4">
                        {navItems.map((item) => (
                            <Link
                                key={item.href}
                                href={item.href}
                                className="hover:text-foreground hover:underline"
                            >
                                {item.label}
                            </Link>
                        ))}
                    </div>
                </div>
            </footer>
        </div>
    );
}
