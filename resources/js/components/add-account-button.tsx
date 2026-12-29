import { Form } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { start } from '@/routes/clients/meta/add';

export function AddAccountButton() {
    return (
        <Form {...start.form()} className="shrink-0">
            {({ processing }) => (
                <DropdownMenuItem
                    asChild
                    disabled={processing}
                    onSelect={(event) => event.preventDefault()}
                >
                    <Button
                        type="submit"
                        disabled={processing}
                        variant="ghost"
                        className="min-h-11 w-full justify-start px-2"
                    >
                        <Plus aria-hidden="true" /> Add Account
                    </Button>
                </DropdownMenuItem>
            )}
        </Form>
    );
}
