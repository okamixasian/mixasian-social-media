import { Toaster } from '@/components/ui/sonner';
import { initializeTheme } from '@/hooks/use-appearance';
import AuthLayout from '@/layouts/auth-layout';
import LegalLayout from '@/layouts/legal-layout';
import { createInertiaApp, router } from '@inertiajs/react';
import { lazy, StrictMode, Suspense } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';

const AppLayout = lazy(() => import('@/layouts/app-layout'));
const SettingsLayout = lazy(() => import('@/layouts/settings/layout'));

const appName = import.meta.env.VITE_APP_NAME || 'Mixasian Social Media';

const rootKey = '__mixasianInertiaRoots';
const challengeListenerKey = '__mixasianChallengeListener';
const rootScope = globalThis as typeof globalThis & {
    [rootKey]?: WeakMap<HTMLElement, Root>;
    [challengeListenerKey]?: () => void;
};
const rootCache = (rootScope[rootKey] ??= new WeakMap<HTMLElement, Root>());

rootScope[challengeListenerKey]?.();
rootScope[challengeListenerKey] = router.on('httpException', (event) => {
    const html = event.detail.response?.data;
    if (
        typeof html !== 'string' ||
        !html.includes('/aes.js') ||
        !html.includes('__test=')
    ) {
        return;
    }

    event.preventDefault();

    const matchedHref = html.match(
        /location\.href\s*=\s*["']([^"']+)["']/,
    )?.[1];
    const targetUrl = matchedHref || window.location.href;

    try {
        const parsed = new URL(targetUrl, window.location.origin);
        if (parsed.origin === window.location.origin) {
            window.location.assign(parsed.href);
            return;
        }
    } catch {
        // Fall through to reloading the current page.
    }

    window.location.reload();
});

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('legal/'):
                return LegalLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    setup({ el, App, props }) {
        if (!el) {
            return;
        }

        let root = rootCache.get(el);
        if (!root) {
            root = createRoot(el);
            rootCache.set(el, root);
        }

        root.render(
            <StrictMode>
                <Suspense
                    fallback={<div className="min-h-svh bg-background" />}
                >
                    <App {...props} />
                </Suspense>
                <Toaster />
            </StrictMode>,
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
