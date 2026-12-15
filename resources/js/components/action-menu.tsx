import { Ellipsis, Pencil, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

export function ActionMenu({
    itemName,
    onEdit,
    onDelete,
    children,
}: {
    itemName: string;
    onEdit?: () => void;
    onDelete?: () => void;
    children?: ReactNode;
}) {
    return (
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    aria-label={'Actions for ' + itemName}
                    className="shrink-0 text-muted-foreground data-[state=open]:border-hover-border data-[state=open]:bg-hover-surface data-[state=open]:text-hover-foreground"
                >
                    <Ellipsis aria-hidden="true" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                sideOffset={6}
                collisionPadding={8}
                className="min-w-36"
            >
                {children}
                {onEdit && (
                    <DropdownMenuItem onSelect={onEdit}>
                        <Pencil aria-hidden="true" /> Edit
                    </DropdownMenuItem>
                )}
                {onDelete && (
                    <DropdownMenuItem variant="destructive" onSelect={onDelete}>
                        <Trash2 aria-hidden="true" /> Delete
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
