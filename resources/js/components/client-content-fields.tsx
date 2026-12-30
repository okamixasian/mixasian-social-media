import { PublishingAccounts } from '@/components/publishing-accounts';
import { useContentEditor, useDraftPreviews } from '@/hooks/use-content-editor';
import type { DraftForm } from '@/hooks/use-content-editor';
import { router } from '@inertiajs/react';
import { useEffect, useLayoutEffect, useRef } from 'react';
import { ClientContentPreview } from '@/components/client-content-preview';
import { ClientDraftFileDrop } from '@/components/client-draft-file-drop';
import { ClientScheduleTimePicker } from '@/components/client-schedule-time-picker';
import { ReelFramePicker } from '@/components/reel-frame-picker';
import InputError from '@/components/input-error';
import { patchDraft } from '@/lib/content-editor';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type {
    ClientDraft,
    ClientSummary,
    ContentFormat,
    MetaSummary,
    MetaProfilePictures,
} from '@/types/client-content';
import { formats } from '@/types/client-content';

import { uploadLimit } from '@/lib/content-editor';
export function ClientContentFields({
    client,
    connection,
    accountPictures,
    draft,
    editor,
    batch = false,
    preparing = false,
}: {
    client: ClientSummary;
    connection: MetaSummary | null;
    accountPictures?: MetaProfilePictures | null;
    draft?: ClientDraft;
    editor: ReturnType<typeof useContentEditor>;
    batch?: boolean;
    preparing?: boolean;
}) {
    const {
        form,
        sizeError,
        setSizeError,
        inactiveUploads,
        setInactiveUploads,
        uploadBytes,
    } = editor;
    const captionRef = useRef<HTMLTextAreaElement>(null);
    const { data, errors, setData } = form;
    const processing = form.processing || preparing;
    const slot = data.slot;
    const settings = formats[data.format];
    const shouldLoadPictures =
        connection !== null &&
        !connection.needs_reconnect &&
        accountPictures === undefined;
    const keepMedia = draft?.format === data.format;
    const savedMedia = keepMedia
        ? draft.media.filter(
              (_, index) => !data.remove_media_indexes.includes(index),
          )
        : [];
    const savedCover =
        !data.remove_cover && data.format === 'reels' && draft?.coverUrl
            ? { url: draft.coverUrl, name: 'Current cover', video: false }
            : null;
    const previews = useDraftPreviews(data);
    const activeAssets = data.media
        .map((file) => previews.get(file))
        .filter((preview) => preview !== undefined);
    const previewMedia = data.media.length ? activeAssets : savedMedia;
    const reelVideo = previewMedia[0]?.video ? previewMedia[0].url : null;
    const activeCover = data.cover ? previews.get(data.cover) : null;
    const savedMusic = keepMedia ? draft?.music : null;
    const activeMusic = data.music
        ? previews.get(data.music)
        : data.remove_music
          ? null
          : savedMusic;
    const filesError = Object.entries(errors).find(([key]) =>
        key.startsWith('media.'),
    )?.[1];
    const platformError = Object.entries(errors).find(([key]) =>
        key.startsWith('platforms.'),
    )?.[1];

    useLayoutEffect(() => {
        const caption = captionRef.current;
        if (!caption || CSS.supports('field-sizing', 'content')) return;

        // Browser lama membutuhkan pengukuran ulang saat teks atau lebar berubah.
        function fitText(field: HTMLTextAreaElement) {
            field.style.marginBottom = `${field.offsetHeight}px`;
            field.style.height = 'auto';
            const borders = field.offsetHeight - field.clientHeight;
            field.style.height = `${field.scrollHeight + borders}px`;
            field.style.removeProperty('margin-bottom');
        }

        fitText(caption);
        let width = caption.clientWidth;
        let frame = 0;
        const observer = new ResizeObserver(() => {
            if (caption.clientWidth === width) return;
            width = caption.clientWidth;
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(() => fitText(caption));
        });
        observer.observe(caption);
        return () => {
            observer.disconnect();
            cancelAnimationFrame(frame);
        };
    }, [data.caption, data.format]);

    useEffect(() => {
        if (!shouldLoadPictures) return;

        let cancel: (() => void) | undefined;
        router.reload({
            only: ['publishAccountPictures'],
            preserveErrors: true,
            showProgress: false,
            onCancelToken: (token) => {
                cancel = () => token.cancel();
            },
            onHttpException: () => false,
            onNetworkError: () => false,
        });

        return () => cancel?.();
    }, [shouldLoadPictures]);

    function updateDraft(changes: Partial<DraftForm>) {
        setData(patchDraft(changes));
    }

    function changeFormat(format: ContentFormat) {
        if (format === data.format) return;

        const { [format]: next, ...remaining } = inactiveUploads;
        setInactiveUploads({
            ...remaining,
            [data.format]: {
                media: data.media,
                cover: data.cover,
                remove_cover: data.remove_cover,
                music: data.music,
                remove_music: data.remove_music,
            },
        });
        const file = data.media[0];
        const compatible =
            batch &&
            data.media.length === 1 &&
            file &&
            (format === 'story' ||
                (format === 'reels') === /\.mp4$/i.test(file.name));
        updateDraft({
            format,
            media: next?.media ?? (compatible ? [file] : []),

            cover: next?.cover ?? null,
            remove_cover: next?.remove_cover ?? false,
            music: next?.music ?? null,
            remove_music: next?.remove_music ?? false,
        });
        const uploadErrors = Object.keys(errors).filter(
            (key): key is keyof typeof errors =>
                key === 'media' ||
                key.startsWith('media.') ||
                key === 'cover' ||
                key === 'remove_cover' ||
                key === 'music' ||
                key === 'remove_music',
        );
        if (uploadErrors.length > 0) form.clearErrors(...uploadErrors);
        setSizeError('');
    }
    return (
        <div className="grid min-h-0 min-w-0 [scrollbar-gutter:stable] auto-rows-max content-start gap-4 overflow-y-auto overscroll-contain md:[scrollbar-gutter:auto] md:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)] md:grid-rows-[minmax(0,1fr)] md:overflow-hidden">
            <div className="grid min-w-0 content-start gap-4 p-1 md:min-h-0 md:[scrollbar-gutter:stable] md:overflow-y-auto md:overscroll-contain">
                <PublishingAccounts
                    connection={connection}
                    accountPictures={accountPictures}
                    processing={processing}
                    locked={draft?.status === 'scheduled'}
                    value={data.platforms}
                    onChange={(value) => updateDraft({ platforms: value })}
                    error={errors.platforms || platformError}
                />
                <ClientScheduleTimePicker
                    value={slot}
                    disabled={processing || !client.is_active}
                    error={errors.slot}
                    onChange={(value) => {
                        updateDraft({ slot: value });
                        form.clearErrors('slot');
                    }}
                />
                <fieldset>
                    <legend className="mb-2 text-sm font-medium">
                        Content type
                    </legend>
                    <div className="flex flex-wrap gap-2">
                        {(Object.keys(formats) as ContentFormat[]).map(
                            (format) => (
                                <Button
                                    key={format}
                                    type="button"
                                    size="sm"
                                    variant={
                                        data.format === format
                                            ? 'default'
                                            : 'outline'
                                    }
                                    aria-pressed={data.format === format}
                                    disabled={processing}
                                    onClick={() => changeFormat(format)}
                                >
                                    {formats[format].label}
                                </Button>
                            ),
                        )}
                    </div>
                    <InputError message={errors.format} />
                </fieldset>
                {data.format !== 'story' && (
                    <div className="grid min-w-0 gap-2">
                        <Label htmlFor="content-caption">Caption</Label>
                        <Textarea
                            ref={captionRef}
                            id="content-caption"
                            className="field-sizing-content min-w-0 resize-none overflow-hidden wrap-anywhere"
                            maxLength={2200}
                            placeholder="Write your caption"
                            value={data.caption}
                            onChange={(event) =>
                                updateDraft({
                                    caption: event.currentTarget.value,
                                })
                            }
                            disabled={processing}
                        />
                        <InputError message={errors.caption} />
                    </div>
                )}
                <ClientDraftFileDrop
                    key={data.format}
                    id="content-files"
                    label={
                        savedMedia.length > 0
                            ? 'Replace media (optional)'
                            : 'Upload content'
                    }
                    accept={settings.accept}
                    multiple={settings.multiple}
                    replaceInTile={data.format === 'reels'}
                    maxFiles={settings.multiple ? 10 : 1}
                    required={!keepMedia}
                    disabled={processing}
                    files={data.media}
                    previews={activeAssets}
                    savedFiles={savedMedia}
                    onRemoveSaved={
                        draft && savedMedia.length > 1
                            ? (index) =>
                                  updateDraft({
                                      remove_media_indexes: [
                                          ...data.remove_media_indexes,
                                          draft.media.indexOf(
                                              savedMedia[index],
                                          ),
                                      ],
                                  })
                            : undefined
                    }
                    help={settings.help + ' Total upload limit is 48 MB.'}
                    error={sizeError || errors.media || filesError}
                    onFilesChange={(files) => {
                        updateDraft({ media: files });
                        setSizeError('');
                    }}
                />
                {data.format === 'reels' && (
                    <div className="grid min-w-0 gap-2">
                        <ClientDraftFileDrop
                            id="content-cover"
                            label="Cover image (optional)"
                            accept={formats.feed.accept}
                            replaceInTile
                            disabled={processing}
                            files={data.cover ? [data.cover] : []}
                            previews={activeCover ? [activeCover] : []}
                            savedFiles={savedCover ? [savedCover] : []}
                            onRemoveSaved={() =>
                                updateDraft({ remove_cover: true })
                            }
                            help="One JPEG, PNG, or WebP image, up to 8 MB."
                            error={errors.cover}
                            onFilesChange={(files) => {
                                updateDraft({ cover: files[0] ?? null });
                                setSizeError('');
                            }}
                        />
                        {reelVideo && (
                            <ReelFramePicker
                                key={reelVideo}
                                src={reelVideo}
                                disabled={processing}
                                remainingBytes={uploadLimit - uploadBytes}
                                onChoose={(cover) => {
                                    updateDraft({
                                        cover,
                                        remove_cover: false,
                                    });
                                    form.clearErrors('cover', 'remove_cover');
                                    setSizeError('');
                                }}
                            />
                        )}
                        {data.remove_cover &&
                            draft?.coverUrl &&
                            !data.cover && (
                                <Button
                                    type="button"
                                    variant="link"
                                    size="sm"
                                    className="w-fit px-0"
                                    disabled={processing}
                                    onClick={() =>
                                        updateDraft({ remove_cover: false })
                                    }
                                >
                                    Restore saved cover
                                </Button>
                            )}
                    </div>
                )}
                {data.format !== 'feed' && (
                    <div className="grid min-w-0 gap-2">
                        <Label htmlFor="content-music">Music (optional)</Label>
                        <Input
                            id="content-music"
                            type="file"
                            accept=".mp3,.wav,audio/mpeg,audio/wav,audio/x-wav"
                            aria-describedby="content-music-help"
                            disabled={processing}
                            onChange={(event) => {
                                const file = event.currentTarget.files?.[0];
                                if (!file) return;
                                updateDraft({
                                    music: file,
                                    remove_music: false,
                                });
                                form.clearErrors('music');
                                setSizeError('');
                                event.currentTarget.value = '';
                            }}
                        />
                        <p
                            id="content-music-help"
                            className="text-xs text-muted-foreground"
                        >
                            MP3 or WAV, up to 8 MB. Music replaces the original
                            video audio.
                            {data.format === 'story' &&
                                ' A photo with music becomes a 15-second video.'}
                        </p>
                        <InputError
                            message={
                                errors.music ||
                                Object.entries(errors).find(
                                    ([key]) =>
                                        key === 'rendered_music_video' ||
                                        key === 'music_source',
                                )?.[1]
                            }
                        />
                        {activeMusic && (
                            <div className="grid min-w-0 gap-2 rounded-md border bg-muted/30 p-2">
                                <div className="flex items-center justify-between gap-2">
                                    <p className="min-w-0 text-sm wrap-anywhere">
                                        {activeMusic.name}
                                    </p>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={processing}
                                        onClick={() => {
                                            updateDraft({
                                                music: null,
                                                remove_music: !!savedMusic,
                                            });
                                            setSizeError('');
                                        }}
                                    >
                                        Remove
                                    </Button>
                                </div>
                                <audio
                                    key={activeMusic.url}
                                    src={activeMusic.url}
                                    controls
                                    preload="none"
                                    aria-label="Music preview"
                                    className="w-full"
                                />
                            </div>
                        )}
                        {data.remove_music && savedMusic && !data.music && (
                            <Button
                                type="button"
                                variant="link"
                                size="sm"
                                className="w-fit px-0"
                                disabled={processing}
                                onClick={() =>
                                    updateDraft({ remove_music: false })
                                }
                            >
                                Restore saved music
                            </Button>
                        )}
                    </div>
                )}
            </div>
            <div
                role="region"
                aria-label="Content preview pane"
                tabIndex={0}
                className="min-w-0 rounded-lg p-1 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset md:min-h-0 md:[scrollbar-gutter:stable] md:overflow-y-auto md:overscroll-contain"
            >
                <ClientContentPreview
                    clientName={client.name}
                    connection={connection}
                    accountPictures={accountPictures}
                    destinations={data.platforms}
                    format={data.format}
                    files={previewMedia}
                    cover={activeCover?.url ?? savedCover?.url ?? null}
                    text={
                        data.format === 'story' ? data.link_label : data.caption
                    }
                />
            </div>
        </div>
    );
}
