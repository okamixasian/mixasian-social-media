import { useContentEditor } from '@/hooks/use-content-editor';
import { useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { ClientContentFields } from '@/components/client-content-fields';
import { scheduleReturnQuery } from '@/components/client-schedule-navigation';
import InputError from '@/components/input-error';
import { Spinner } from '@/components/ui/spinner';
import {
    convertImageToJpegIfNeeded,
    uploadDraftFilesDirectly,
} from '@/lib/direct-upload';
import { presign } from '@/routes/clients/media';
import { uploadLimit } from '@/lib/content-editor';
import { witaSlot } from '@/lib/client-content-time';
import { draftActionLabel, initialDraft } from '@/lib/content-editor';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { store, update } from '@/routes/clients/content';
import type {
    ClientDraft,
    ClientScheduleContext,
    ClientSummary,
    MetaSummary,
    MetaProfilePictures,
} from '@/types/client-content';
import { formats } from '@/types/client-content';

export function ClientDraftDialog({
    directMediaUpload,
    client,
    connection,
    accountPictures,
    draft,
    scheduleContext,
    onClose,
}: {
    directMediaUpload: boolean;
    client: ClientSummary;
    connection: MetaSummary | null;
    accountPictures?: MetaProfilePictures | null;
    draft?: ClientDraft;
    scheduleContext?: ClientScheduleContext;
    onClose: () => void;
}) {
    const editor = useContentEditor(
        initialDraft(
            client.is_active ? witaSlot(draft?.proposedAtIso) : null,
            draft,
        ),
    );
    const { form, hasInactiveChanges, uploadBytes, setSizeError } = editor;
    const { data } = form;
    const [uploading, setUploading] = useState(false);
    const [percent, setPercent] = useState(0);
    const scheduled = draft?.status === 'scheduled';
    const settings = formats[data.format];
    const keepMedia = draft?.format === data.format;
    const savingUnfinishedCaption =
        !draft &&
        data.format !== 'story' &&
        data.caption.trim() !== '' &&
        (data.title.trim() === '' || data.media.length === 0);
    const [confirmClose, setConfirmClose] = useState(false);
    async function saveContent(withoutSlot = false) {
        if (uploadBytes + (data.cover?.size ?? 0) > uploadLimit) {
            setSizeError('The total upload must be 48 MB or smaller.');
            return;
        }
        setSizeError('');
        if (!(withoutSlot && savingUnfinishedCaption) && !data.title.trim()) {
            form.setError('title', 'Add a title.');
            return;
        }
        const route = draft
            ? update.form.patch(
                  { client: client.id, contentItem: draft.id },
                  {
                      query: scheduleReturnQuery(scheduleContext),
                  },
              )
            : store.form(client.id, {
                  query: scheduleReturnQuery(scheduleContext),
              });

        setUploading(true);
        setPercent(0);
        try {
            const convert = data.platforms.includes('instagram');
            const fitMode =
                data.format === 'story'
                    ? 'story'
                    : convert && data.format === 'feed'
                      ? 'instagram-feed'
                      : undefined;
            const media =
                convert || fitMode
                    ? await Promise.all(
                          data.media.map((file) =>
                              convertImageToJpegIfNeeded(file, {
                                  fitMode,
                                  convertToJpeg: convert,
                              }),
                          ),
                      )
                    : data.media;
            const cover =
                convert && data.cover
                    ? await convertImageToJpegIfNeeded(data.cover)
                    : data.cover;
            const remote =
                directMediaUpload && (media.length || cover || data.music)
                    ? await uploadDraftFilesDirectly({
                          presignUrl: presign.url(client.id),
                          format: data.format,
                          media,
                          cover,
                          music: data.music,
                          onProgress: setPercent,
                      })
                    : null;
            form.transform(
                ({
                    media: _media,
                    cover: _cover,
                    music,
                    remove_media_indexes,
                    ...values
                }) => ({
                    ...values,
                    ...(draft ? { expected_status: draft.status } : {}),
                    ...(withoutSlot && !scheduled
                        ? {
                              slot: null,
                              save_incomplete: savingUnfinishedCaption,
                          }
                        : {}),
                    ...(keepMedia &&
                    !media.length &&
                    remove_media_indexes.length
                        ? { remove_media_indexes }
                        : {}),
                    ...(remote
                        ? {
                              ...(remote.remote_media
                                  ? { remote_media: remote.remote_media }
                                  : {}),
                              ...(remote.remote_cover
                                  ? { remote_cover: remote.remote_cover }
                                  : {}),
                              ...(remote.remote_music
                                  ? { remote_music: remote.remote_music }
                                  : {}),
                          }
                        : { media, cover, music }),
                }),
            );
            form.post(route.action, {
                forceFormData: !remote,
                preserveScroll: Boolean(scheduleContext),
                onSuccess: onClose,
                onHttpException: (response) => {
                    setSizeError(
                        response.status === 413
                            ? 'Ukuran unggahan melebihi batas server.'
                            : 'Periksa konten sebelum mencoba lagi.',
                    );
                    return false;
                },
                onNetworkError: () => {
                    setSizeError(
                        'Koneksi terputus. Periksa konten sebelum mencoba lagi.',
                    );
                    return false;
                },
            });
        } catch (error) {
            setSizeError(
                error instanceof Error
                    ? error.message
                    : 'Unggahan gagal. Coba lagi.',
            );
        } finally {
            setUploading(false);
        }
    }

    return (
        <ContentEditorDialog
            editor={editor}
            publicationError={
                Object.entries(form.errors).find(
                    ([key]) =>
                        key.startsWith('remote_') ||
                        key.startsWith('remove_media_indexes') ||
                        key === 'expected_status',
                )?.[1]
            }
            preparationStage={
                uploading ? 'Menyiapkan media ' + percent + '%' : undefined
            }

            onSaveDraft={
                !scheduled && data.slot ? () => saveContent(true) : undefined
            }
            client={client}
            connection={connection}
            accountPictures={accountPictures}
            draft={draft}
            title={
                scheduled
                    ? 'Edit scheduled content'
                    : draft
                      ? 'Edit draft'
                      : 'Add content'
            }
            description={
                (scheduled
                    ? 'Update the content and schedule for '
                    : data.slot
                      ? 'Schedule publication for '
                      : draft
                        ? 'Update the draft for '
                        : 'Save a draft for ') +
                client.name +
                '.'
            }
            actionLabel={draftActionLabel(data.slot, draft)}
            submitDisabled={
                (scheduled && !data.slot) ||
                (!keepMedia &&
                    data.media.length === 0 &&
                    (!savingUnfinishedCaption || !!data.slot)) ||
                data.platforms.length === 0
            }
            onSubmit={() => saveContent(!data.slot && !scheduled)}
            onCancel={() => {
                if (uploading) return;
                if (form.isDirty || hasInactiveChanges) setConfirmClose(true);
                else onClose();
            }}
        >
            <Dialog open={confirmClose} onOpenChange={setConfirmClose}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {scheduled
                                ? 'Discard your changes?'
                                : savingUnfinishedCaption
                                  ? 'Save this caption as a draft?'
                                  : 'Save your changes?'}
                        </DialogTitle>
                        <DialogDescription>
                            {scheduled
                                ? 'Your original content and schedule will stay unchanged.'
                                : savingUnfinishedCaption ||
                                    (data.slot && !draft)
                                  ? 'You can save this as an unscheduled draft in Content.'
                                  : 'You can continue editing from the Content tab.'}
                            {!scheduled &&
                                hasInactiveChanges &&
                                ` Only media for ${settings.label} will be saved.`}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            Discard changes
                        </Button>
                        <Button
                            type="button"
                            onClick={() => {
                                setConfirmClose(false);
                                if (!scheduled) void saveContent(true);
                            }}
                        >
                            {scheduled ? 'Keep editing' : 'Save as Draft'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </ContentEditorDialog>
    );
}

type ContentEditorDialogProps = ComponentProps<typeof ClientContentFields> & {
    title: string;
    description: string;
    actionLabel: string;
    submitDisabled?: boolean;
    publicationError?: string;
    preparationStage?: string;
    onSaveDraft?: () => void;
    onSubmit: () => void;
    onCancel: () => void;
    children: ReactNode;
};

export function ContentEditorDialog({
    title,
    description,
    actionLabel,
    submitDisabled,
    publicationError,
    preparationStage,
    onSubmit,
    onSaveDraft,
    onCancel,
    children,
    ...fields
}: ContentEditorDialogProps) {
    const { processing, progress } = fields.editor.form;

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !processing) onCancel();
            }}
        >
            <DialogContent className="h-[min(44rem,calc(100dvh-2rem))] w-[calc(100%-2rem)] grid-rows-[auto_minmax(0,1fr)] overflow-hidden p-4 sm:max-w-5xl sm:p-6">
                <DialogHeader className="min-w-0 pr-8 text-left">
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription className="wrap-anywhere">
                        {description}
                    </DialogDescription>
                    <InputError message={publicationError} />
                </DialogHeader>
                <form
                    noValidate={fields.batch}
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (!processing && !preparationStage && !submitDisabled)
                            onSubmit();
                    }}
                    className="grid min-h-0 min-w-0 grid-rows-[minmax(0,1fr)_auto] gap-4"
                >
                    <ClientContentFields
                        {...fields}
                        preparing={!!preparationStage}
                    />
                    <DialogFooter className="flex-row flex-wrap justify-end border-t pt-3">
                        {preparationStage && (
                            <p
                                role="status"
                                className="mr-auto flex items-center gap-2 self-center text-xs text-muted-foreground"
                            >
                                <Spinner aria-hidden="true" />{' '}
                                {preparationStage}
                            </p>
                        )}
                        {processing && (
                            <p
                                role="status"
                                className="mr-auto self-center text-xs text-muted-foreground"
                            >
                                Uploading
                                {progress
                                    ? ' ' + progress.percentage + '%'
                                    : '…'}
                            </p>
                        )}
                        <DialogClose asChild>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={processing}
                            >
                                {preparationStage
                                    ? 'Cancel processing'
                                    : 'Cancel'}
                            </Button>
                        </DialogClose>
                        {onSaveDraft && (
                            <Button
                                type="button"
                                variant="outline"
                                disabled={processing || !!preparationStage}
                                onClick={onSaveDraft}
                            >
                                Save as Draft
                            </Button>
                        )}
                        <Button
                            type="submit"
                            disabled={
                                processing ||
                                !!preparationStage ||
                                submitDisabled
                            }
                        >
                            {actionLabel}
                        </Button>
                    </DialogFooter>
                </form>
                {children}
            </DialogContent>
        </Dialog>
    );
}
