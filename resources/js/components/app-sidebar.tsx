import { Link, router, usePage } from '@inertiajs/react';
import { CloudUpload, UserRoundCog } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import AppLogo from '@/components/app-logo';
import { NavClientAccounts } from '@/components/nav-client-accounts';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarTrigger,
    useSidebar,
} from '@/components/ui/sidebar';
import {
    readLastClientId,
    saveLastClientId,
    sidebarClientContext,
} from '@/lib/sidebar-client';
import type { ClientPageProps } from '@/lib/sidebar-client';
import { home, uploadActivity } from '@/routes';
import { show } from '@/routes/clients';
import { index as usersIndex } from '@/routes/users';

const adminItems = [
    { title: 'Upload Activity', href: uploadActivity(), icon: CloudUpload },
    { title: 'User', href: usersIndex(), icon: UserRoundCog },
];

export function AppSidebar() {
    const { open, setOpenMobile } = useSidebar();
    const { component, props } = usePage<ClientPageProps>();
    const { auth } = props;
    const userId = auth.user.id;
    const [lastId, setLastId] = useState(() => readLastClientId(userId));
    const { selected, activeTab, rememberedId, homeClientId } =
        sidebarClientContext(component, props, lastId);
    const openingClient = useRef<number | undefined>(undefined);

    function handleClearSelection() {
        openingClient.current = undefined;
        setLastId(null);
        saveLastClientId(userId, null);
        setOpenMobile(false);
        router.visit(home(), { replace: true });
    }

    useEffect(() => {
        setLastId(rememberedId);
        saveLastClientId(userId, rememberedId);
    }, [userId, rememberedId]);

    useEffect(() => {
        if (openingClient.current === homeClientId) return;
        openingClient.current = homeClientId;
        if (homeClientId !== undefined) {
            router.visit(show(homeClientId, { query: { tab: 'detail' } }), {
                replace: true,
            });
        }
    }, [homeClientId]);

    return (
        <Sidebar
            variant="sidebar"
            collapsible="icon"
            mobileSide="bottom"
            id="mixasian-sidebar"
            className="border-sidebar-border"
        >
            <SidebarHeader className="flex-row items-center gap-1 px-[15px] pt-[22px] pb-0 group-data-[collapsible=icon]:flex-col group-data-[collapsible=icon]:px-2">
                <SidebarMenu className="flex-1 items-center">
                    <SidebarMenuItem className="w-full group-data-[collapsible=icon]:w-auto">
                        <SidebarMenuButton
                            asChild
                            className="h-[35px] justify-center p-0 group-data-[collapsible=icon]:p-0!"
                        >
                            <Link
                                href={home()}
                                aria-label="Mixasian home"
                                onClick={() => setOpenMobile(false)}
                            >
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                <SidebarTrigger
                    className="hidden size-8 shrink-0 min-[821px]:inline-flex"
                    aria-label={open ? 'Collapse sidebar' : 'Expand sidebar'}
                    aria-controls="mixasian-sidebar"
                    aria-expanded={open}
                    title={open ? 'Collapse sidebar' : 'Expand sidebar'}
                />
            </SidebarHeader>

            <SidebarContent className="mt-[30px] gap-0 px-[15px] group-data-[collapsible=icon]:mt-4 group-data-[collapsible=icon]:px-1.5">
                <NavClientAccounts
                    client={selected}
                    tab={activeTab}
                    onClearSelection={handleClearSelection}
                />
                {auth.canManageWorkspace && (
                    <div className="mt-auto pt-6">
                        <NavMain label="Admin" items={adminItems} />
                    </div>
                )}
            </SidebarContent>

            <SidebarFooter className="mx-[15px] mt-4 mb-5 border-t border-sidebar-border px-0 pt-3 pb-0 group-data-[collapsible=icon]:mx-2">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
