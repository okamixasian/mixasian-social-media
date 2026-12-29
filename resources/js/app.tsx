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
const challengeListenersKey = '__mixasianChallengeListeners';
const rootScope = globalThis as typeof globalThis & {
    [rootKey]?: WeakMap<HTMLElement, Root>;
    [challengeListenersKey]?: Array<() => void>;
};
const rootCache = (rootScope[rootKey] ??= new WeakMap<HTMLElement, Root>());

// Hapus parameter ?i=1 / ?i=2 bawaan challenge aes.js free-hosting.org dari address bar
const stripHostingChallengeParam = () => {
    const url = new URL(window.location.href);
    const marker = url.searchParams.get('i');
    if (marker === null || !/^\d+$/.test(marker)) {
        return;
    }

    url.searchParams.delete('i');
    window.history.replaceState(
        window.history.state,
        '',
        `${url.pathname}${url.search}${url.hash}`,
    );
};

stripHostingChallengeParam();

for (const removeListener of rootScope[challengeListenersKey] ?? []) {
    removeListener();
}

let lastVisitMethod = 'get';
rootScope[challengeListenersKey] = [
    router.on('before', (event) => {
        lastVisitMethod = event.detail.visit.method;
    }),
    router.on('navigate', () => {
        stripHostingChallengeParam();
    }),
    router.on('httpException', (event) => {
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
            // Request GET selalu aman diikuti agar pindah menu cukup 1 klik;
            // request non-GET hanya diikuti jika pathname sama dengan halaman aktif agar tidak 405
            const isSafeTarget =
                parsed.origin === window.location.origin &&
                (lastVisitMethod === 'get' ||
                    parsed.pathname === window.location.pathname);

            if (isSafeTarget) {
                window.location.assign(parsed.href);
                return;
            }
        } catch {
            // Fall through to reloading the current page.
        }

        window.location.reload();
    }),
];

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'shared-schedule':
                return [];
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
