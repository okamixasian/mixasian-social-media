import { Link, usePage } from '@inertiajs/react';
import { CalendarDays, ChevronDown, UserRound } from 'lucide-react';
import { useState } from 'react';
import { ClientAccountAvatars } from '@/components/client-account-avatars';
import {
    clientScheduleHref,
    useClientScheduleNavigation,
} from '@/components/client-schedule-navigation';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { show } from '@/routes/clients';

export function NavClientAccounts() {
    const {
        props: { sidebarClients },
        url,
    } = usePage();
    const { isMobile, setOpen, setOpenMobile, state } = useSidebar();
    const { schedules } = useClientScheduleNavigation();
    const [expandedAccounts, setExpandedAccounts] = useState<
        Record<number, boolean>
    >({});
    const collapsed = !isMobile && state === 'collapsed';
    const currentUrl = new URL(url, 'http://localhost');
    const tab = currentUrl.searchParams.get('tab') ?? 'publish';

    return (
        <SidebarGroup className="mt-8 p-0 group-data-[collapsible=icon]:mt-5">
            <SidebarGroupLabel
                asChild
                className="mb-2.5 h-auto px-0 text-xs leading-[1.45] font-medium text-muted-foreground group-data-[collapsible=icon]:hidden"
            >
                <h2 id="sidebar-client-accounts">Account</h2>
            </SidebarGroupLabel>
            {sidebarClients.length === 0 ? (
                <p className="px-2 text-xs leading-[1.45] text-muted-foreground group-data-[collapsible=icon]:hidden">
                    No client accounts
                </p>
            ) : (
                <SidebarMenu
                    aria-labelledby="sidebar-client-accounts"
                    className="gap-1"
                >
                    {sidebarClients.map((client) => {
                        const thisClient =
                            currentUrl.pathname === show.url(client.id);
                        const scheduleActive = thisClient && tab === 'publish';
                        const detailActive = thisClient && tab === 'detail';
                        const expanded =
                            !collapsed &&
                            (expandedAccounts[client.id] ??
                                (scheduleActive || detailActive));

                        return (
                            <Collapsible
                                key={client.id}
                                asChild
                                open={expanded}
                                onOpenChange={(next) => {
                                    if (collapsed && next) setOpen(true);
                                    setExpandedAccounts((accounts) => ({
                                        ...accounts,
                                        [client.id]: next,
                                    }));
                                }}
                            >
                                <SidebarMenuItem className="min-w-0">
                                    <CollapsibleTrigger asChild>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            aria-label={
                                                'Account menu for ' +
                                                client.name
                                            }
                                            title={
                                                collapsed
                                                    ? client.name
                                                    : undefined
                                            }
                                            className="group/account-trigger h-auto min-h-10 w-full justify-start gap-2 rounded-lg px-1 py-1 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0 data-[state=open]:bg-hover-surface data-[state=open]:text-hover-foreground"
                                        >
                                            <ClientAccountAvatars
                                                compact
                                                clientId={client.id}
                                                clientName={client.name}
                                                connection={
                                                    client.meta_connection
                                                }
                                            />
                                            <span
                                                className="min-w-0 flex-1 truncate text-left text-sm font-medium group-data-[collapsible=icon]:hidden"
                                                title={client.name}
                                            >
                                                {client.name}
                                            </span>
                                            <ChevronDown
                                                aria-hidden="true"
                                                className="text-muted-foreground transition-transform group-data-[collapsible=icon]:hidden group-data-[state=open]/account-trigger:rotate-180 motion-reduce:transition-none"
                                            />
                                        </Button>
                                    </CollapsibleTrigger>
                                    <CollapsibleContent asChild>
                                        <SidebarMenuSub>
                                            <SidebarMenuSubItem>
                                                <SidebarMenuSubButton
                                                    asChild
                                                    isActive={scheduleActive}
                                                    className="h-10 min-[821px]:h-8"
                                                >
                                                    <Link
                                                        prefetch
                                                        href={clientScheduleHref(
                                                            client.id,
                                                            schedules[
                                                                client.id
                                                            ],
                                                        )}
                                                        aria-current={
                                                            scheduleActive
                                                                ? 'page'
                                                                : undefined
                                                        }
                                                        onClick={() =>
                                                            setOpenMobile(false)
                                                        }
                                                    >
                                                        <CalendarDays aria-hidden="true" />
                                                        Schedule
                                                    </Link>
                                                </SidebarMenuSubButton>
                                            </SidebarMenuSubItem>
                                            <SidebarMenuSubItem>
                                                <SidebarMenuSubButton
                                                    asChild
                                                    isActive={detailActive}
                                                    className="h-10 min-[821px]:h-8"
                                                >
                                                    <Link
                                                        prefetch
                                                        href={show(client.id, {
                                                            query: {
                                                                tab: 'detail',
                                                            },
                                                        })}
                                                        aria-current={
                                                            detailActive
                                                                ? 'page'
                                                                : undefined
                                                        }
                                                        onClick={() =>
                                                            setOpenMobile(false)
                                                        }
                                                    >
                                                        <UserRound aria-hidden="true" />
                                                        Detail Account
                                                    </Link>
                                                </SidebarMenuSubButton>
                                            </SidebarMenuSubItem>
                                        </SidebarMenuSub>
                                    </CollapsibleContent>
                                </SidebarMenuItem>
                            </Collapsible>
                        );
                    })}
                </SidebarMenu>
            )}
        </SidebarGroup>
    );
}
