import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { NavItem } from '@/types';

type Item = Omit<NavItem, 'href'> & {
    href?: NavItem['href'];
    isActive?: boolean;
};

export function NavMain({
    items,
    label = 'Main Menu',
    children,
}: {
    items: Item[];
    label?: string;
    children?: ReactNode;
}) {
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    const { setOpenMobile } = useSidebar();

    return (
        <SidebarGroup className="p-0">
            <SidebarGroupLabel className="mb-2.5 h-auto px-0 text-xs leading-[1.45] font-medium text-muted-foreground group-data-[collapsible=icon]:hidden">
                {label}
            </SidebarGroupLabel>
            <nav aria-label={label}>
                <SidebarMenu className="gap-[3px] group-data-[collapsible=icon]:items-center">
                    {children}
                    {items.map(({ href, icon: Icon, title, isActive }) => {
                        const active =
                            isActive ??
                            (href !== undefined && isCurrentOrParentUrl(href));
                        const content = (
                            <>
                                {Icon && <Icon aria-hidden="true" />}
                                <span className="group-data-[collapsible=icon]:sr-only">
                                    {title}
                                </span>
                            </>
                        );
                        const className =
                            'h-11 gap-[11px] rounded-[8px] px-[10px] text-[13px] font-semibold text-muted-foreground data-[active=true]:text-sidebar-foreground disabled:opacity-75 group-data-[collapsible=icon]:justify-center';

                        return (
                            <SidebarMenuItem key={title}>
                                {href ? (
                                    <SidebarMenuButton
                                        asChild
                                        isActive={active}
                                        tooltip={title}
                                        className={className}
                                    >
                                        <Link
                                            prefetch
                                            href={href}
                                            aria-current={
                                                active && isCurrentUrl(href)
                                                    ? 'page'
                                                    : active
                                                      ? 'location'
                                                      : undefined
                                            }
                                            onClick={() => setOpenMobile(false)}
                                        >
                                            {content}
                                        </Link>
                                    </SidebarMenuButton>
                                ) : (
                                    <SidebarMenuButton
                                        type="button"
                                        disabled
                                        className={className}
                                    >
                                        {content}
                                    </SidebarMenuButton>
                                )}
                            </SidebarMenuItem>
                        );
                    })}
                </SidebarMenu>
            </nav>
        </SidebarGroup>
    );
}
