import { Form } from '@inertiajs/react';
import { Plus, UsersRound } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ActionMenu } from '@/components/action-menu';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRowHeader,
} from '@/components/ui/table';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { UserClientAssignments } from '@/components/user-client-assignments';
import { WorkspaceFilterBar } from '@/components/workspace-filter-bar';
import {
    WorkspacePage,
    WorkspacePagination,
} from '@/components/workspace-page';
import type { PageData } from '@/components/workspace-page';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import { index, store } from '@/routes/users';
import { update } from '@/routes/users/clients';
import type { User } from '@/types';

type Client = { id: number; name: string };
type WorkspaceUser = Pick<User, 'id' | 'name' | 'email' | 'role'> & {
    assigned_clients: Client[];
};
type UserFilters = { search: string; role: 'all' | User['role'] };
type Props = {
    users: PageData<WorkspaceUser>;
    clients: Client[];
    filters: UserFilters;
};

const roleSelect = {
    name: 'role',
    label: 'Filter by role',
    options: [
        { value: 'all', label: 'All roles' },
        { value: 'admin', label: 'Admin' },
        { value: 'team', label: 'Team' },
    ],
};

export default function Users({ users, clients, filters }: Props) {
    const getInitials = useInitials();
    const [adding, setAdding] = useState(false);
    const [member, setMember] = useState<WorkspaceUser | null>(null);
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const selected = users.data.find((user) => user.id === selectedId);

    useEffect(() => {
        if (selectedId !== null && !selected) setSelectedId(null);
    }, [selectedId, selected]);

    return (
        <WorkspacePage
            title="User"
            action={
                <Button onClick={() => setAdding(true)}>
                    <Plus /> Add team member
                </Button>
            }
        >
            <div
                className={cn(
                    'grid min-w-0 grid-cols-1 items-start gap-4',
                    selected &&
                        'min-[821px]:grid-cols-[minmax(0,1fr)_clamp(14rem,30%,22rem)]',
                )}
            >
                <div className="@container min-w-0 overflow-hidden rounded-lg border bg-card text-card-foreground">
                    <WorkspaceFilterBar
                        resource="users"
                        url={index.url()}
                        search={filters.search}
                        selection={filters.role}
                        searchPlaceholder="Search by name or email"
                        searchMaxLength={255}
                        select={roleSelect}
                    />
                    <Table>
                        <TableHeader>
                            <tr>
                                <TableHead>User</TableHead>
                                <TableHead className="w-20 @min-[32rem]:w-24">
                                    Role
                                </TableHead>
                                <TableHead className="hidden w-40 @min-[32rem]:table-cell">
                                    Client Assignments
                                </TableHead>
                                <TableHead className="w-14">
                                    <span className="sr-only">Actions</span>
                                </TableHead>
                            </tr>
                        </TableHeader>
                        <TableBody>
                            {users.data.map((user) => (
                                <tr
                                    key={user.id}
                                    data-state={
                                        selectedId === user.id
                                            ? 'selected'
                                            : undefined
                                    }
                                    className={cn(
                                        'cursor-pointer transition-colors duration-150 motion-reduce:transition-none',
                                        selectedId === user.id
                                            ? 'bg-primary/[0.06] dark:bg-primary/10'
                                            : 'hover:not-has-[[aria-haspopup=menu]:hover]:bg-hover-surface hover:not-has-[[aria-haspopup=menu]:hover]:text-hover-foreground has-[th:focus-within]:bg-hover-surface',
                                    )}
                                    onClick={(event) => {
                                        if (
                                            event.target instanceof Element &&
                                            event.currentTarget.contains(
                                                event.target,
                                            ) &&
                                            !event.target.closest('button')
                                        ) {
                                            setSelectedId(user.id);
                                        }
                                    }}
                                >
                                    <TableRowHeader className="relative align-middle">
                                        {selectedId === user.id && (
                                            <span
                                                aria-hidden="true"
                                                className="pointer-events-none absolute inset-y-2 left-0 w-[3px] rounded-r-full bg-primary"
                                            />
                                        )}
                                        <div className="flex min-w-0 items-center gap-2.5">
                                            <Avatar
                                                aria-hidden="true"
                                                className="hidden @min-[26rem]:flex"
                                            >
                                                <AvatarFallback className="bg-accent text-xs text-accent-foreground">
                                                    {getInitials(user.name)}
                                                </AvatarFallback>
                                            </Avatar>
                                            <div className="min-w-0 wrap-anywhere">
                                                <button
                                                    id={'user-name-' + user.id}
                                                    type="button"
                                                    className="max-w-full cursor-pointer rounded-sm text-left wrap-anywhere focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none aria-expanded:text-primary"
                                                    aria-expanded={
                                                        selectedId === user.id
                                                    }
                                                    onClick={() =>
                                                        setSelectedId(user.id)
                                                    }
                                                >
                                                    {user.name}
                                                </button>
                                                <div className="mt-0.5 text-xs font-normal text-muted-foreground">
                                                    {user.email}
                                                </div>
                                                <div className="mt-2 text-xs font-normal @min-[32rem]:hidden">
                                                    <span className="sr-only">
                                                        Assigned clients:{' '}
                                                    </span>
                                                    <AssignmentCount
                                                        user={user}
                                                    />
                                                </div>
                                            </div>
                                        </div>
                                    </TableRowHeader>
                                    <TableCell className="align-middle">
                                        <Badge
                                            variant={
                                                user.role === 'admin'
                                                    ? 'secondary'
                                                    : 'outline'
                                            }
                                        >
                                            {user.role === 'admin'
                                                ? 'Admin'
                                                : 'Team'}
                                        </Badge>
                                    </TableCell>
                                    <TableCell className="hidden align-middle @min-[32rem]:table-cell">
                                        <AssignmentCount user={user} />
                                    </TableCell>
                                    <TableCell className="px-2 py-2 text-right align-middle last:pr-2">
                                        {user.role === 'team' && (
                                            <ActionMenu itemName={user.name}>
                                                <DropdownMenuItem
                                                    onSelect={() =>
                                                        setMember(user)
                                                    }
                                                >
                                                    <UsersRound aria-hidden="true" />
                                                    Assign clients
                                                </DropdownMenuItem>
                                            </ActionMenu>
                                        )}
                                    </TableCell>
                                </tr>
                            ))}
                            {users.data.length === 0 && (
                                <tr>
                                    <TableCell
                                        colSpan={4}
                                        className="py-12 text-center text-muted-foreground"
                                    >
                                        {users.total === 0
                                            ? 'No users match your filters.'
                                            : 'No users on this page.'}
                                    </TableCell>
                                </tr>
                            )}
                        </TableBody>
                    </Table>
                    <WorkspacePagination page={users} />
                </div>

                {selected && (
                    <UserClientAssignments
                        user={selected}
                        onClose={() => {
                            setSelectedId(null);
                            document
                                .getElementById('user-name-' + selected.id)
                                ?.focus({ preventScroll: true });
                        }}
                    />
                )}
            </div>

            <Dialog open={adding} onOpenChange={setAdding}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Add team member</DialogTitle>
                        <DialogDescription>
                            Create a Team account for a colleague.
                        </DialogDescription>
                    </DialogHeader>
                    <Form
                        {...store.form()}
                        onSuccess={() => setAdding(false)}
                        className="grid gap-4"
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="team-name">Name</Label>
                                    <Input
                                        id="team-name"
                                        name="name"
                                        placeholder="Enter full name"
                                        autoComplete="off"
                                        required
                                        maxLength={255}
                                        aria-invalid={Boolean(errors.name)}
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="team-email">Email</Label>
                                    <Input
                                        id="team-email"
                                        name="email"
                                        placeholder="name@example.com"
                                        type="email"
                                        autoComplete="off"
                                        required
                                        maxLength={255}
                                        aria-invalid={Boolean(errors.email)}
                                    />
                                    <InputError message={errors.email} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="team-password">
                                        Password
                                    </Label>
                                    <PasswordInput
                                        id="team-password"
                                        name="password"
                                        placeholder="Enter password"
                                        autoComplete="new-password"
                                        required
                                        aria-invalid={Boolean(errors.password)}
                                    />
                                    <InputError message={errors.password} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="team-password-confirmation">
                                        Confirm password
                                    </Label>
                                    <PasswordInput
                                        id="team-password-confirmation"
                                        name="password_confirmation"
                                        placeholder="Re-enter password"
                                        autoComplete="new-password"
                                        required
                                    />
                                </div>
                                <DialogFooter>
                                    <DialogClose asChild>
                                        <Button type="button" variant="outline">
                                            Cancel
                                        </Button>
                                    </DialogClose>
                                    <Button type="submit" disabled={processing}>
                                        Create team account
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={member !== null}
                onOpenChange={(open) => !open && setMember(null)}
            >
                {member && (
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Assign clients</DialogTitle>
                            <DialogDescription className="wrap-anywhere">
                                Choose the clients {member.name} can access.
                            </DialogDescription>
                        </DialogHeader>
                        <Form
                            {...update.form(member.id)}
                            onSuccess={() => setMember(null)}
                            className="grid gap-4"
                        >
                            {({ errors, processing }) => (
                                <>
                                    {clients.length > 0 ? (
                                        <fieldset className="max-h-56 space-y-1 overflow-y-auto rounded-md border p-2">
                                            <legend className="sr-only">
                                                Clients
                                            </legend>
                                            {clients.map((client) => (
                                                <Label
                                                    key={client.id}
                                                    className="flex min-h-9 cursor-pointer items-center gap-3 rounded px-2 py-1 transition-colors hover:bg-hover-surface hover:text-hover-foreground"
                                                >
                                                    <Checkbox
                                                        name="client_ids[]"
                                                        value={String(
                                                            client.id,
                                                        )}
                                                        defaultChecked={member.assigned_clients.some(
                                                            (assigned) =>
                                                                assigned.id ===
                                                                client.id,
                                                        )}
                                                    />
                                                    <span className="wrap-anywhere">
                                                        {client.name}
                                                    </span>
                                                </Label>
                                            ))}
                                        </fieldset>
                                    ) : (
                                        <p className="text-sm text-muted-foreground">
                                            Add a client in Client Account to
                                            assign it here.
                                        </p>
                                    )}
                                    <InputError
                                        message={
                                            errors.client_ids ||
                                            Object.entries(errors).find(
                                                ([key]) =>
                                                    key.startsWith(
                                                        'client_ids.',
                                                    ),
                                            )?.[1]
                                        }
                                    />
                                    <DialogFooter>
                                        <DialogClose asChild>
                                            <Button
                                                type="button"
                                                variant="outline"
                                            >
                                                Cancel
                                            </Button>
                                        </DialogClose>
                                        <Button
                                            type="submit"
                                            disabled={
                                                processing ||
                                                clients.length === 0
                                            }
                                        >
                                            Save assignments
                                        </Button>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                )}
            </Dialog>
        </WorkspacePage>
    );
}

function AssignmentCount({ user }: { user: WorkspaceUser }) {
    if (user.role === 'admin' || user.assigned_clients.length === 0) {
        return (
            <span className="text-muted-foreground">
                {user.role === 'admin' ? 'All clients' : 'None assigned'}
            </span>
        );
    }

    const count = user.assigned_clients.length;
    return (
        <span>
            {count} {count === 1 ? 'client' : 'clients'}
        </span>
    );
}

Users.layout = { showDesktopHeader: false };
