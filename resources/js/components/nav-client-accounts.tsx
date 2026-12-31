import { Link, usePage } from '@inertiajs/react';
import {
    CalendarDays,
    ChartNoAxesColumn,
    Check,
    ChevronDown,
    FileBarChart2,
    House,
    Search,
    Settings,
    UsersRound,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { AddAccountButton } from '@/components/add-account-button';
import { ClientAccountAvatars } from '@/components/client-account-avatars';
import {
    clientScheduleHref,
    useClientScheduleNavigation,
} from '@/components/client-schedule-navigation';
import { NavMain } from '@/components/nav-main';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { SidebarMenuButton, useSidebar } from '@/components/ui/sidebar';
import {
    createSidebarSearch,
    filterSidebarClients,
} from '@/lib/sidebar-client';
import { cn } from '@/lib/utils';
import { show } from '@/routes/clients';
import { index as clientReportsIndex } from '@/routes/clients/reports';
import type { NavItem } from '@/types';
import type { ClientTab, SidebarClient } from '@/types/client-content';

function ClientAvatars({ client }: { client: SidebarClient }) {
    return (
        <ClientAccountAvatars
            compact
            clientId={client.id}
            clientName={client.name}
            connection={client.meta_connection}
        />
    );
}

function ClientPicker({
    clients,
    selected,
    onClearSelection,
}: {
    clients: SidebarClient[];
    selected?: SidebarClient;
    onClearSelection?: () => void;
}) {
    const { isMobile, setOpenMobile } = useSidebar();
    const {
        url,
        props: { auth },
    } = usePage();
    const canAdd = auth.canManageWorkspace;
    const searchInput = useRef<HTMLInputElement>(null);
    const results = useRef<HTMLDivElement>(null);
    const [pendingSearch, setPendingSearch] = useState<string | null>(null);
    const [appliedSearch, setAppliedSearch] = useState('');
    const [filter] = useState(() =>
        createSidebarSearch((query) => {
            setAppliedSearch(query);
            setPendingSearch(null);
            results.current?.scrollTo(0, 0);
        }),
    );
    const filtered = useMemo(
        () => filterSidebarClients(clients, appliedSearch),
        [clients, appliedSearch],
    );
    const search = pendingSearch ?? appliedSearch;
    const pending = pendingSearch !== null;
    const empty = clients.length === 0;
    const label = selected?.name ?? 'Pilih akun';

    useEffect(() => {
        filter.update('');
        return filter.cancel;
    }, [url, filter]);

    function updateSearch(value: string) {
        setPendingSearch(value);
        filter.update(value);
    }

    function handleSearchKey(event: KeyboardEvent<HTMLInputElement>) {
        if (event.key === 'Escape') return;

        event.stopPropagation();
        if (event.nativeEvent.isComposing) return;
        if (!['ArrowDown', 'ArrowUp', 'Tab'].includes(event.key)) return;

        event.preventDefault();
        const items = event.currentTarget
            .closest('[role="menu"]')
            ?.querySelectorAll<HTMLElement>(
                '[role="menuitem"]:not([aria-disabled="true"])',
            );
        if (!items?.length) return;

        const last =
            event.key === 'ArrowUp' || (event.key === 'Tab' && event.shiftKey);
        items[last ? items.length - 1 : 0].focus();
    }

    function handleMenuKey(event: KeyboardEvent<HTMLDivElement>) {
        if (
            event.key === 'Tab' ||
            (event.key === 'ArrowUp' &&
                event.target ===
                    event.currentTarget.querySelector('[role="menuitem"]'))
        ) {
            event.preventDefault();
            searchInput.current?.focus();
        } else if (
            event.key.length === 1 &&
            event.key !== ' ' &&
            !event.ctrlKey &&
            !event.metaKey &&
            !event.altKey &&
            !event.nativeEvent.isComposing
        ) {
            event.preventDefault();
            searchInput.current?.focus();
            updateSearch(search + event.key);
        }
    }

    return (
        <DropdownMenu
            onOpenChange={(open) => {
                if (!open) updateSearch('');
            }}
        >
            <DropdownMenuTrigger asChild disabled={empty && !canAdd}>
                <SidebarMenuButton
                    size="lg"
                    tooltip={label}
                    aria-label={
                        selected ? 'Pilih akun, akun aktif: ' + label : label
                    }
                    className="mb-2 h-12 gap-2 rounded-lg bg-sidebar-accent px-2 text-[13px] font-semibold text-sidebar-accent-foreground group-data-[collapsible=icon]:mx-auto group-data-[collapsible=icon]:size-[52px]! group-data-[collapsible=icon]:justify-center"
                >
                    {selected ? (
                        <ClientAvatars client={selected} />
                    ) : (
                        <UsersRound aria-hidden="true" />
                    )}
                    <span className="min-w-0 flex-1 truncate group-data-[collapsible=icon]:hidden">
                        {label}
                    </span>
                    {(!empty || canAdd) && (
                        <ChevronDown
                            aria-hidden="true"
                            className="group-data-[collapsible=icon]:hidden"
                        />
                    )}
                </SidebarMenuButton>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="start"
                side="right"
                sideOffset={isMobile ? 0 : 8}
                collisionPadding={12}
                onKeyDown={handleMenuKey}
                className={cn(
                    'flex max-h-[min(22rem,var(--radix-dropdown-menu-content-available-height))] w-72 max-w-[calc(100vw-2rem)] flex-col overflow-hidden rounded-lg',
                    isMobile &&
                        'data-[side=left]:translate-x-full data-[side=right]:-translate-x-full',
                )}
            >
                <div className="relative mb-1 shrink-0 border-b p-2">
                    <Search
                        aria-hidden="true"
                        className="pointer-events-none absolute top-1/2 left-5 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        ref={searchInput}
                        autoFocus
                        autoComplete="off"
                        aria-label="Cari klien"
                        placeholder="Cari klien"
                        className="pl-9"
                        value={search}
                        onChange={(event) =>
                            updateSearch(event.currentTarget.value)
                        }
                        onKeyDown={handleSearchKey}
                    />
                </div>
                <div
                    ref={results}
                    aria-busy={pending}
                    className="min-h-0 overflow-y-auto overscroll-contain"
                >
                    {!pending && filtered.length === 0 && (
                        <p
                            role="status"
                            className="px-3 py-4 text-center text-sm text-muted-foreground"
                        >
                            Klien tidak ditemukan.
                        </p>
                    )}
                    {filtered.map((client) => {
                        const current = selected?.id === client.id;
                        return (
                            <DropdownMenuItem
                                key={client.id}
                                asChild
                                textValue={client.name}
                            >
                                <Link
                                    href={show(client.id, {
                                        query: { tab: 'detail' },
                                    })}
                                    aria-current={current ? 'true' : undefined}
                                    className="min-h-11 aria-current:font-semibold"
                                    onSuccess={() => setOpenMobile(false)}
                                >
                                    <ClientAvatars client={client} />
                                    <span className="min-w-0 flex-1 wrap-anywhere">
                                        {client.name}
                                    </span>
                                    {current && (
                                        <Check
                                            aria-hidden="true"
                                            className="size-4 text-primary"
                                        />
                                    )}
                                </Link>
                            </DropdownMenuItem>
                        );
                    })}
                </div>
                {(canAdd || selected) && <DropdownMenuSeparator />}
                {canAdd && <AddAccountButton />}
                {selected && onClearSelection && (
                    <DropdownMenuItem
                        className="min-h-11 px-2 text-muted-foreground"
                        onSelect={onClearSelection}
                    >
                        <X aria-hidden="true" />
                        Hilangkan pilihan
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

export function NavClientAccounts({
    client,
    tab,
    onClearSelection,
}: {
    client?: SidebarClient;
    tab?: ClientTab;
    onClearSelection?: () => void;
}) {
    const { sidebarClients, auth } = usePage().props;
    const { schedules } = useClientScheduleNavigation();
    const items: (NavItem & { isActive?: boolean })[] = client
        ? [
              {
                  title: 'Home',
                  href: show(client.id, { query: { tab: 'detail' } }),
                  icon: House,
                  isActive: tab === 'detail' || tab === 'meta',
              },
              {
                  title: 'Schedule',
                  href: clientScheduleHref(client.id, schedules[client.id]),
                  icon: CalendarDays,
                  isActive: tab === 'publish' || tab === 'content',
              },
              {
                  title: 'Insight',
                  href: show(client.id, { query: { tab: 'insight' } }),
                  icon: ChartNoAxesColumn,
                  isActive: tab === 'insight',
              },
              {
                  title: 'Reports',
                  href: clientReportsIndex(client.id),
                  icon: FileBarChart2,
                  isActive: tab === 'reports',
              },
              ...(auth.canManageWorkspace
                  ? [
                        {
                            title: 'Setting Account',
                            href: show(client.id, {
                                query: { tab: 'settings' },
                            }),
                            icon: Settings,
                            isActive: tab === 'settings',
                        },
                    ]
                  : []),
          ]
        : [];

    return (
        <NavMain label="Client" items={items}>
            <ClientPicker
                clients={sidebarClients}
                selected={client}
                onClearSelection={onClearSelection}
            />
        </NavMain>
    );
}
