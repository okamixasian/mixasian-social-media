import type {
    ClientSummary,
    ClientTab,
    SidebarClient,
} from '@/types/client-content';

export type ClientPageProps = {
    client?: ClientSummary;
    tab?: ClientTab;
};

function storageKey(userId: number) {
    return 'mixasian.lastClient.' + userId;
}

export function readLastClientId(userId: number): string | null {
    const key = storageKey(userId);
    try {
        const saved = window.localStorage.getItem(key);
        if (saved !== null) return saved;
    } catch {
        // Fallback ke sessionStorage jika localStorage tidak tersedia.
    }

    try {
        return window.sessionStorage.getItem(key);
    } catch {
        return null;
    }
}

export function saveLastClientId(userId: number, id: string | null) {
    const key = storageKey(userId);
    try {
        if (id === null) {
            window.localStorage.removeItem(key);
        } else {
            window.localStorage.setItem(key, id);
        }
    } catch {
        if (id !== null) return;
    }

    try {
        window.sessionStorage.removeItem(key);
    } catch {
        // Abaikan jika sessionStorage tidak tersedia.
    }
}

export function createSidebarSearch(apply: (query: string) => void) {
    let timer: ReturnType<typeof setTimeout> | undefined;

    function cancel() {
        clearTimeout(timer);
    }

    function update(value: string) {
        cancel();
        if (!value.trim()) {
            apply(value);
            return;
        }
        timer = setTimeout(() => apply(value), 300);
    }

    return { update, cancel };
}

export function filterSidebarClients(clients: SidebarClient[], search: string) {
    const query = search.trim().toLowerCase();

    return query
        ? clients.filter((client) => client.name.toLowerCase().includes(query))
        : clients;
}

export function sidebarClientContext(
    component: string,
    props: ClientPageProps & { sidebarClients: SidebarClient[] },
    lastId: string | null,
) {
    const isReports =
        component === 'reports/index' || component === 'reports/show';
    const workspace =
        component === 'clients/show' ||
        component === 'clients/bulk-schedule' ||
        isReports;
    const showRemembered =
        component === 'home' ||
        component === 'upload-activity' ||
        component === 'users/index' ||
        component === 'clients/connect-meta';
    const id = workspace ? props.client?.id.toString() : lastId;
    const client = props.sidebarClients.find(
        (account) => account.id.toString() === id,
    );

    // Klien yang dibuka secara eksplisit tetap bisa dipakai untuk reconnect atau reaktivasi.
    const restorable = client?.can_restore ? client : undefined;

    return {
        homeClientId: component === 'home' ? restorable?.id : undefined,
        selected: workspace ? client : showRemembered ? restorable : undefined,
        activeTab: isReports
            ? 'reports'
            : workspace
              ? (props.tab ?? 'publish')
              : undefined,
        rememberedId: restorable?.id.toString() ?? null,
    };
}
