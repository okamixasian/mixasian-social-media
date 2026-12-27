import { usePage } from '@inertiajs/react';
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { ClientScheduleNavigationProvider } from '@/components/client-schedule-navigation';
import { ClientProfilePicturesProvider } from '@/components/client-profile-pictures';
import { TooltipProvider } from '@/components/ui/tooltip';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
    showDesktopHeader = true,
}: AppLayoutProps) {
    const { auth } = usePage().props;

    return (
        <TooltipProvider delayDuration={0}>
            <ClientProfilePicturesProvider key={auth.user?.id}>
                <ClientScheduleNavigationProvider>
                    <AppShell variant="sidebar">
                        <AppSidebar />
                        <AppContent
                            variant="sidebar"
                            className="min-w-0 overflow-x-clip"
                        >
                            <AppSidebarHeader
                                breadcrumbs={breadcrumbs}
                                showDesktopHeader={showDesktopHeader}
                            />
                            {children}
                        </AppContent>
                    </AppShell>
                </ClientScheduleNavigationProvider>
            </ClientProfilePicturesProvider>
        </TooltipProvider>
    );
}
