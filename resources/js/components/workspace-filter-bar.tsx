import { router, usePage } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type FilterValues = { search: string; selection: string };
type Props = FilterValues & {
    resource: 'clients' | 'users';
    url: string;
    searchPlaceholder: string;
    searchMaxLength: number;
    select: {
        name: string;
        label: string;
        options: readonly { value: string; label: string }[];
    };
};

export function WorkspaceFilterBar({
    search,
    selection,
    resource,
    url,
    searchPlaceholder,
    searchMaxLength,
    select,
}: Props) {
    const { errors } = usePage().props;
    const [draft, setDraft] = useState({ search, selection });
    const applied = useRef({ search, selection });
    const searchTimer = useRef<ReturnType<typeof setTimeout> | undefined>(
        undefined,
    );

    useEffect(() => {
        return () => clearTimeout(searchTimer.current);
    }, []);

    useEffect(() => {
        if (
            applied.current.search === search &&
            applied.current.selection === selection
        )
            return;

        clearTimeout(searchTimer.current);
        applied.current = { search, selection };
        setDraft({ search, selection });
    }, [search, selection]);

    function apply(next: FilterValues) {
        clearTimeout(searchTimer.current);
        applied.current = { ...next, search: next.search.trim() };
        router.get(
            url,
            {
                search: applied.current.search || undefined,
                [select.name]:
                    next.selection === 'all' ? undefined : next.selection,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: [resource, 'filters', 'errors'],
            },
        );
    }

    return (
        <form
            aria-label={'Filter ' + resource}
            className="border-b p-4"
            onSubmit={(event) => {
                event.preventDefault();
                apply(draft);
            }}
        >
            <div className="flex flex-wrap items-center gap-2">
                <div className="relative min-w-0 flex-1 basis-44 sm:mr-auto sm:max-w-xs">
                    <Search
                        aria-hidden="true"
                        className="pointer-events-none absolute top-2.5 left-3 size-4 text-muted-foreground"
                    />
                    <Input
                        aria-label={'Search ' + resource}
                        className="pl-9"
                        name="search"
                        placeholder={searchPlaceholder}
                        maxLength={searchMaxLength}
                        value={draft.search}
                        onChange={(event) => {
                            const next = {
                                ...draft,
                                search: event.currentTarget.value,
                            };
                            setDraft(next);
                            clearTimeout(searchTimer.current);
                            searchTimer.current = setTimeout(
                                () => apply(next),
                                300,
                            );
                        }}
                    />
                </div>
                <Select
                    name={select.name}
                    value={draft.selection}
                    onValueChange={(selection) => {
                        const next = { ...draft, selection };
                        setDraft(next);
                        apply(next);
                    }}
                >
                    <SelectTrigger
                        aria-label={select.label}
                        className="min-w-32"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {select.options.map(({ value, label }) => (
                            <SelectItem key={value} value={value}>
                                {label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                {(draft.search !== '' || draft.selection !== 'all') && (
                    <Button
                        type="button"
                        variant="ghost"
                        onClick={() => {
                            const cleared = { search: '', selection: 'all' };
                            setDraft(cleared);
                            apply(cleared);
                        }}
                    >
                        Clear
                    </Button>
                )}
            </div>
            <InputError message={errors.search || errors[select.name]} />
        </form>
    );
}
