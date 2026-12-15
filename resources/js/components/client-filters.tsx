import { WorkspaceFilterBar } from '@/components/workspace-filter-bar';
import { index } from '@/routes/clients';

export type ClientFilters = {
    search: string;
    status: 'all' | 'active' | 'inactive';
};

const statusSelect = {
    name: 'status',
    label: 'Filter by status',
    options: [
        { value: 'all', label: 'All statuses' },
        { value: 'active', label: 'Active' },
        { value: 'inactive', label: 'Inactive' },
    ],
};

export function ClientFilterBar({ filters }: { filters: ClientFilters }) {
    return (
        <WorkspaceFilterBar
            resource="clients"
            url={index.url()}
            search={filters.search}
            selection={filters.status}
            searchPlaceholder="Search clients"
            searchMaxLength={120}
            select={statusSelect}
        />
    );
}
