import { AlertCircleIcon, Copy, Trash2 } from 'lucide-react';
import { useState, useEffect } from 'react';
import { useContentEditor } from '@/hooks/use-content-editor';
import { ContentEditorDialog } from '@/components/client-draft-dialog';
import { BatchTimePicker } from '@/components/client-schedule-time-picker';
import type { DraftForm } from '@/hooks/use-content-editor';
import { ClientContentMedia } from '@/components/client-content-preview';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogHeader,
    DialogFooter,
} from '@/components/ui/dialog';
import InputError from '@/components/input-error';
import { isVideo } from '@/lib/bulk-schedule';
import type { BatchRow, ReviewIssue } from '@/lib/bulk-schedule';
import { cn } from '@/lib/utils';
import { formats } from '@/types/client-content';
import type {
    ClientSummary,
    MetaProfilePictures,
    MetaSummary,
} from '@/types/client-content';

function usePreviewUrl(file?: File | null) {
    const [preview, setPreview] = useState<{ file: File; url: string }>();
    useEffect(() => {
        if (!file) return;
        const url = URL.createObjectURL(file);
        setPreview({ file, url });
        return () => URL.revokeObjectURL(url);
    }, [file]);
    return preview?.file === file ? preview?.url : undefined;
}

type Props = {
    row: BatchRow;
    number: number;
    connection: MetaSummary | null;
    issue?: ReviewIssue;
    disabled: boolean;
    onSlot: (slot: string) => void;
    onEdit: () => void;
    onDuplicate: () => void;
    onRemove: () => void;
};

export function BulkScheduleItem({
    row,
    number,
    connection,
    issue,
    disabled,
    onSlot,
    onEdit,
    onDuplicate,
    onRemove,
}: Props) {
    const { content } = row;
    const { media, title, format, platforms, caption } = content;
    const first = media[0];
    const url = usePreviewUrl(first);
    const cover = usePreviewUrl(content.cover);
    const name = title.trim() || 'Tanpa judul';
    const label = 'Konten ' + number;
    const scheduleIssue =
        issue?.kind === 'conflict' || issue?.kind === 'schedule';
    const issueId = 'bulk-issue-' + row.id;
    const validation = issue && (
        <Alert
            variant="destructive"
            className={cn(
                'min-w-0 gap-x-2 border-destructive-foreground/40 bg-destructive/5 px-3 py-2',
                issue.kind === 'schedule' &&
                    '@min-[48rem]:order-last @min-[48rem]:col-span-full',
            )}
        >
            <AlertCircleIcon aria-hidden="true" />
            <InputError
                id={issueId}
                className="min-w-0 wrap-anywhere text-inherit dark:text-inherit"
                message={issue.message}
            />
        </Alert>
    );
    return (
        <li
            id={'bulk-row-' + row.id}
            className="grid min-w-0 scroll-mt-6 scroll-mb-48 gap-2 border-b p-4 last:border-0 sm:scroll-mb-32 sm:px-5"
        >
            <div className="grid min-w-0 items-start gap-3 @min-[48rem]:grid-cols-[minmax(0,1fr)_22rem_5rem] @min-[48rem]:gap-y-2">
                <div className="relative flex min-w-0 items-center gap-3">
                    <div className="w-16 shrink-0">
                        <ClientContentMedia
                            layout="thumbnail"
                            format={format}
                            cover={cover ?? null}
                            files={
                                first && url
                                    ? [
                                          {
                                              url,
                                              name: first.name,
                                              video: isVideo(first),
                                          },
                                      ]
                                    : []
                            }
                        />
                    </div>
                    <div className="grid min-w-0 flex-1 gap-1">
                        <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                            <span>#{number}</span>
                            <Badge variant="secondary">
                                {formats[format].label}
                                {media.length > 1 ? ' · ' + media.length : ''}
                            </Badge>
                        </div>
                        <button
                            type="button"
                            disabled={disabled}
                            onClick={onEdit}
                            aria-describedby={
                                issue?.kind === 'content' ? issueId : undefined
                            }
                            aria-label={'Edit ' + label + ' — ' + name}
                            className="cursor-pointer text-left text-sm font-semibold outline-none after:absolute after:-inset-1.5 after:z-10 after:rounded-md after:transition focus-visible:after:ring-2 focus-visible:after:ring-ring enabled:hover:underline enabled:hover:after:bg-primary/5 enabled:hover:after:ring-1 enabled:hover:after:ring-primary/40 disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            <span className="line-clamp-2 wrap-anywhere">
                                {name}
                            </span>
                        </button>
                        {format !== 'story' && caption.trim() && (
                            <p className="line-clamp-2 text-sm wrap-anywhere whitespace-pre-line text-muted-foreground">
                                {caption}
                            </p>
                        )}
                        <p className="flex min-w-0 flex-wrap gap-x-3 text-xs text-muted-foreground">
                            {platforms.map((platform) => {
                                const account =
                                    platform === 'facebook'
                                        ? connection?.facebook_page_name
                                        : connection?.instagram_username;
                                const platformName =
                                    platform === 'facebook'
                                        ? 'Facebook'
                                        : 'Instagram';
                                const destination = account
                                    ? platformName +
                                      (platform === 'facebook'
                                          ? ' · '
                                          : ' · @') +
                                      account
                                    : platformName;
                                return (
                                    <span
                                        key={platform}
                                        className="max-w-full min-w-0 truncate"
                                        title={destination}
                                    >
                                        {destination}
                                    </span>
                                );
                            })}
                        </p>
                    </div>
                </div>
                <div
                    className={cn(
                        'grid min-w-0 gap-2',
                        issue?.kind === 'schedule' && '@min-[48rem]:contents',
                    )}
                >
                    <BatchTimePicker
                        errorId={scheduleIssue ? issueId : undefined}
                        label={label + ' · ' + name}

                        value={content.slot}
                        disabled={disabled}
                        onChange={(slot) => {
                            if (slot) onSlot(slot);
                        }}
                    />
                    {scheduleIssue && validation}
                </div>
                <div className="flex items-center justify-end gap-1 max-sm:[&_button]:size-11">
                    {format === 'story' && (
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            disabled={disabled}
                            title="Duplikat Story"
                            aria-label={'Duplikat Story ' + number}
                            onClick={onDuplicate}
                        >
                            <Copy />
                        </Button>
                    )}
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        aria-label={'Hapus ' + label}
                        title="Hapus konten"
                        disabled={disabled}
                        onClick={onRemove}
                    >
                        <Trash2 />
                    </Button>
                </div>
            </div>
            {!scheduleIssue && validation}
        </li>
    );
}

export function BulkItemEditor({
    row,
    isNew,
    client,
    connection,
    pictures,
    onSave,
    onClose,
    onDirtyChange,
    errors,
}: {
    row: BatchRow;
    isNew: boolean;
    client: ClientSummary;
    connection: MetaSummary | null;
    pictures?: MetaProfilePictures | null;
    onSave: (values: DraftForm) => void;
    onClose: () => void;
    onDirtyChange: (dirty: boolean) => void;
    errors?: Record<string, string>;
}) {
    const editor = useContentEditor(row.content);
    // Inertia clones initial File objects. Preserve the batch identities for unchanged inputs.
    const [initial] = useState(editor.form.data);
    const { setError } = editor.form;
    useEffect(() => {
        if (errors) setError(errors);
    }, [errors, setError]);
    const [discard, setDiscard] = useState(false);
    const changed = editor.form.isDirty || editor.hasInactiveChanges;
    useEffect(() => {
        onDirtyChange(changed);
        return () => onDirtyChange(false);
    }, [changed, onDirtyChange]);
    function close() {
        if (changed) setDiscard(true);
        else onClose();
    }
    return (
        <ContentEditorDialog
            editor={editor}
            batch
            client={client}
            connection={connection}
            accountPictures={pictures ?? null}
            title={isNew ? 'Tambah konten' : 'Edit konten'}
            description={client.name + ' · Jadwal massal'}
            publicationError={errors?.publication}
            actionLabel="Terapkan perubahan"
            onSubmit={() => {
                const values = editor.form.data;
                onSave({
                    ...values,
                    media: values.media.map((file) => {
                        const index = initial.media.indexOf(file);
                        return index < 0 ? file : row.content.media[index];
                    }),
                    music:
                        values.music === initial.music
                            ? row.content.music
                            : values.music,
                    cover:
                        values.cover === initial.cover
                            ? row.content.cover
                            : values.cover,
                });
            }}
            onCancel={close}
        >
            <DiscardDialog
                open={discard}
                onCancel={() => setDiscard(false)}
                onDiscard={onClose}
            />
        </ContentEditorDialog>
    );
}

export function DiscardDialog({
    open,
    onCancel,
    onDiscard,
}: {
    open: boolean;
    onCancel: () => void;
    onDiscard: () => void;
}) {
    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                if (!value) onCancel();
            }}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Buang perubahan?</DialogTitle>
                    <DialogDescription>
                        Perubahan dan pilihan file yang belum disimpan akan
                        hilang.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" onClick={onCancel}>
                        Lanjut edit
                    </Button>
                    <Button variant="destructive" onClick={onDiscard}>
                        Buang perubahan
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
