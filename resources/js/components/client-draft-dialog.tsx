import { router, useForm } from '@inertiajs/react';
import { CalendarDays, Facebook, Instagram, UserRound } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ClientContentPreview } from '@/components/client-content-preview';
import { scheduleReturnQuery } from '@/components/client-schedule-navigation';
import { ClientDraftFileDrop } from '@/components/client-draft-file-drop';
import type { DraftFilePreview } from '@/components/client-draft-file-drop';
import InputError from '@/components/input-error';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useInitials } from '@/hooks/use-initials';
import {
    convertImageToJpegIfNeeded,
    uploadDraftFilesDirectly,
} from '@/lib/direct-upload';
import { cn } from '@/lib/utils';
import { store, update } from '@/routes/clients/content';
import { presign } from '@/routes/clients/media';
import type {
    ClientDraft,
    ClientPlatform,
    ClientScheduleContext,
    ClientSummary,
    ContentFormat,
    MetaSummary,
    MetaProfilePictures,
} from '@/types/client-content';
import { formats, platforms } from '@/types/client-content';

type DraftForm = {
    title: string;
    format: ContentFormat;
    platforms: ClientPlatform[];
    caption: string;
    link_label: string;
    slot: string | null;
    media: File[];
    cover: File | null;
    remove_cover: boolean;
    music: File | null;
    remove_music: boolean;
};

type DraftUploads = Pick<
    DraftForm,
    'media' | 'cover' | 'remove_cover' | 'music' | 'remove_music'
>;

export function ClientDraftDialog({
    client,
    connection,
    accountPictures,
    directMediaUpload = false,
    slot,
    draft,
    scheduleContext,
    onClose,
}: {
    client: ClientSummary;
    connection: MetaSummary | null;
    accountPictures?: MetaProfilePictures | null;
    directMediaUpload?: boolean;
    slot: string | null;
    draft?: ClientDraft;
    scheduleContext?: ClientScheduleContext;
    onClose: () => void;
}) {
    const form = useForm<DraftForm>({
        title: draft?.title ?? '',
        format: draft?.format ?? 'feed',
        platforms: draft?.platforms ?? ['facebook', 'instagram'],
        caption: draft?.caption ?? '',
        link_label: draft?.link_label ?? '',
        slot,
        media: [],
        cover: null,
        remove_cover: false,
        music: null,
        remove_music: false,
    });
    const { data, errors, processing, progress, setData } = form;
    const settings = formats[data.format];
    const initials = useInitials();
    const shouldLoadPictures =
        connection !== null &&
        !connection.needs_reconnect &&
        accountPictures === undefined;
    const [removedMediaIndexes, setRemovedMediaIndexes] = useState<number[]>(
        [],
    );
    const savedMediaEntries =
        draft?.format === data.format
            ? draft.media
                  .map((asset, index) => ({ asset, index }))
                  .filter(({ index }) => !removedMediaIndexes.includes(index))
            : [];
    const savedMedia = savedMediaEntries.map(({ asset }) => asset);
    const keepMedia = savedMedia.length > 0;
    const savingUnfinishedCaption =
        !draft &&
        data.format !== 'story' &&
        data.caption.trim() !== '' &&
        (data.title.trim() === '' || data.media.length === 0);
    const savedCover =
        !data.remove_cover && data.format === 'reels' && draft?.coverUrl
            ? { url: draft.coverUrl, name: 'Current cover', video: false }
            : null;
    const [assets, setAssets] = useState<DraftFilePreview[]>([]);
    const [coverPreview, setCoverPreview] = useState<DraftFilePreview | null>(
        null,
    );
    const [musicPreview, setMusicPreview] = useState<{
        file: File;
        url: string;
    } | null>(null);
    const [sizeError, setSizeError] = useState('');
    const [directUploading, setDirectUploading] = useState(false);
    const [directProgress, setDirectProgress] = useState<number | null>(null);
    const [confirmClose, setConfirmClose] = useState(false);
    const isBusy = processing || directUploading;
    const [inactiveUploads, setInactiveUploads] = useState<
        Partial<Record<ContentFormat, DraftUploads>>
    >({});
    const hasInactiveChanges = Object.values(inactiveUploads).some(
        ({ media, cover, remove_cover, music, remove_music }) =>
            media.length > 0 ||
            cover !== null ||
            remove_cover ||
            music !== null ||
            remove_music,
    );
    const activeAssets = assets.filter(({ file }) => data.media.includes(file));
    const activeCover = coverPreview?.file === data.cover ? coverPreview : null;
    const savedMusic = draft?.format === data.format ? draft?.music : null;
    const selectedMusic =
        data.music && musicPreview?.file === data.music
            ? { name: data.music.name, url: musicPreview.url }
            : null;
    const activeMusic = data.music
        ? selectedMusic
        : data.remove_music
          ? null
          : savedMusic;
    const filesError = Object.entries(errors).find(([key]) =>
        key.startsWith('media.'),
    )?.[1];
    const platformError = Object.entries(errors).find(([key]) =>
        key.startsWith('platforms.'),
    )?.[1];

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

    useEffect(() => {
        const next = data.media.map((file) => ({
            file,
            name: file.name,
            url: URL.createObjectURL(file),
            video: file.type === 'video/mp4' || /\.mp4$/i.test(file.name),
        }));
        setAssets(next);
        return () => next.forEach((item) => URL.revokeObjectURL(item.url));
    }, [data.media]);

    useEffect(() => {
        const file = data.cover;
        if (file === null) {
            setCoverPreview(null);
            return;
        }

        const url = URL.createObjectURL(file);
        setCoverPreview({ file, name: file.name, url, video: false });
        return () => URL.revokeObjectURL(url);
    }, [data.cover]);

    useEffect(() => {
        const file = data.music;
        if (file === null) {
            setMusicPreview(null);
            return;
        }

        const url = URL.createObjectURL(file);
        setMusicPreview({ file, url });
        return () => URL.revokeObjectURL(url);
    }, [data.music]);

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
        setData((current) => ({
            ...current,
            format,
            media: next?.media ?? [],
            cover: next?.cover ?? null,
            remove_cover: next?.remove_cover ?? false,
            music: next?.music ?? null,
            remove_music: next?.remove_music ?? false,
        }));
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
        setRemovedMediaIndexes([]);
        setSizeError('');
    }

    async function saveDraft(withoutSlot = false) {
        const total = data.media.reduce(
            (size, file) => size + file.size,
            (data.cover?.size ?? 0) + (data.music?.size ?? 0),
        );
        if (total > 48 * 1024 * 1024) {
            setSizeError('The total upload must be 48 MB or smaller.');
            return;
        }
        setSizeError('');
        const route = draft
            ? update.form.patch({ client: client.id, contentItem: draft.id })
            : store.form(client.id, {
                  query: scheduleReturnQuery(scheduleContext),
              });

        const hasFiles =
            data.media.length > 0 || data.cover !== null || data.music !== null;
        const shouldConvertForInstagram =
            data.platforms.includes('instagram') &&
            (data.media.length > 0 || data.cover !== null);

        let preparedMedia = data.media;
        let preparedCover = data.cover;

        if (shouldConvertForInstagram) {
            try {
                preparedMedia = await Promise.all(
                    data.media.map((file) => convertImageToJpegIfNeeded(file)),
                );
                preparedCover = data.cover
                    ? await convertImageToJpegIfNeeded(data.cover)
                    : null;
            } catch (error) {
                setSizeError(
                    error instanceof Error
                        ? error.message
                        : 'Gagal mengonversi gambar ke JPEG. Silakan gunakan file JPG.',
                );
                return;
            }
        }

        if (directMediaUpload) {
            let uploaded = {
                remote_media: null as Awaited<
                    ReturnType<typeof uploadDraftFilesDirectly>
                >['remote_media'],
                remote_cover: null as Awaited<
                    ReturnType<typeof uploadDraftFilesDirectly>
                >['remote_cover'],
                remote_music: null as Awaited<
                    ReturnType<typeof uploadDraftFilesDirectly>
                >['remote_music'],
            };

            if (hasFiles) {
                setDirectUploading(true);
                setDirectProgress(0);
                try {
                    uploaded = await uploadDraftFilesDirectly({
                        presignUrl: presign.url(client.id),
                        format: data.format,
                        media: preparedMedia,
                        cover: preparedCover,
                        music: data.music,
                        onProgress: (percent) => setDirectProgress(percent),
                    });
                } catch (error) {
                    setDirectUploading(false);
                    setDirectProgress(null);
                    setSizeError(
                        error instanceof Error
                            ? error.message
                            : 'Media upload failed. Please try again.',
                    );
                    return;
                }
                setDirectUploading(false);
                setDirectProgress(null);
            }

            form.transform((values) => ({
                title: values.title,
                format: values.format,
                platforms: values.platforms,
                caption: values.caption,
                link_label: values.link_label,
                slot: withoutSlot ? null : values.slot,
                ...(withoutSlot
                    ? { save_incomplete: savingUnfinishedCaption }
                    : {}),
                remove_cover: values.remove_cover,
                remove_music: values.remove_music,
                ...(draft?.format === values.format &&
                removedMediaIndexes.length > 0 &&
                !uploaded.remote_media
                    ? { remove_media_indexes: removedMediaIndexes }
                    : {}),
                ...(uploaded.remote_media
                    ? { remote_media: uploaded.remote_media }
                    : {}),
                ...(uploaded.remote_cover
                    ? { remote_cover: uploaded.remote_cover }
                    : {}),
                ...(uploaded.remote_music
                    ? { remote_music: uploaded.remote_music }
                    : {}),
            }));
            form.post(route.action, {
                preserveScroll: Boolean(scheduleContext),
                onSuccess: onClose,
            });
            return;
        }

        form.transform((values) => {
            const removeIndexes =
                draft?.format === values.format &&
                removedMediaIndexes.length > 0 &&
                preparedMedia.length === 0
                    ? { remove_media_indexes: removedMediaIndexes }
                    : {};

            return withoutSlot
                ? {
                      ...values,
                      media: preparedMedia,
                      cover: preparedCover,
                      slot: null,
                      save_incomplete: savingUnfinishedCaption,
                      ...removeIndexes,
                  }
                : {
                      ...values,
                      media: preparedMedia,
                      cover: preparedCover,
                      ...removeIndexes,
                  };
        });
        form.post(route.action, {
            forceFormData: true,
            preserveScroll: Boolean(scheduleContext),
            onSuccess: onClose,
        });
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (open || isBusy) return;

                if (form.isDirty || hasInactiveChanges) {
                    setConfirmClose(true);
                } else {
                    onClose();
                }
            }}
        >
            <DialogContent className="h-[min(44rem,calc(100dvh-2rem))] w-[calc(100%-2rem)] grid-rows-[auto_minmax(0,1fr)] overflow-hidden p-4 sm:max-w-5xl sm:p-6">
                <DialogHeader className="min-w-0 pr-8 text-left">
                    <DialogTitle>
                        {draft ? 'Edit draft' : 'Add content'}
                    </DialogTitle>
                    <DialogDescription className="wrap-anywhere">
                        {draft
                            ? 'Update the draft for '
                            : slot
                              ? 'Schedule publication for '
                              : 'Save a draft for '}
                        {client.name}.
                    </DialogDescription>
                </DialogHeader>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        void saveDraft();
                    }}
                    className="grid min-h-0 min-w-0 grid-rows-[minmax(0,1fr)_auto] gap-4"
                >
                    <div className="grid min-h-0 min-w-0 [scrollbar-gutter:stable] auto-rows-max content-start gap-4 overflow-y-auto overscroll-contain md:[scrollbar-gutter:auto] md:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)] md:grid-rows-[minmax(0,1fr)] md:overflow-hidden">
                        <div className="grid min-w-0 content-start gap-4 p-1 md:min-h-0 md:[scrollbar-gutter:stable] md:overflow-y-auto md:overscroll-contain">
                            <fieldset className="grid gap-2">
                                <legend className="mb-2 text-sm font-medium">
                                    Publishing accounts
                                </legend>
                                <div className="grid gap-2 lg:grid-cols-2">
                                    {platforms.map(({ key, label }) => {
                                        const isFacebook = key === 'facebook';
                                        const PlatformIcon = isFacebook
                                            ? Facebook
                                            : Instagram;
                                        const name = isFacebook
                                            ? connection?.facebook_page_name
                                            : connection?.instagram_username;
                                        const pictureUrl = isFacebook
                                            ? accountPictures?.facebook_profile_picture_url
                                            : accountPictures?.instagram_profile_picture_url;
                                        const checked =
                                            data.platforms.includes(key);

                                        return (
                                            <Label
                                                key={key}
                                                data-selected={checked}
                                                data-disabled={isBusy}
                                                className="flex min-w-0 cursor-pointer items-center gap-2.5 rounded-lg border p-2.5 leading-tight hover:bg-hover-surface data-[disabled=true]:cursor-not-allowed data-[disabled=true]:opacity-60 data-[selected=true]:border-primary/50 data-[selected=true]:bg-primary/10"
                                            >
                                                <span
                                                    aria-hidden="true"
                                                    className="relative shrink-0"
                                                >
                                                    <Avatar className="size-10">
                                                        <AvatarImage
                                                            src={
                                                                pictureUrl ??
                                                                undefined
                                                            }
                                                            alt=""
                                                            className="object-cover"
                                                            referrerPolicy="no-referrer"
                                                        />
                                                        <AvatarFallback className="text-xs text-muted-foreground">
                                                            {name ? (
                                                                initials(name)
                                                            ) : (
                                                                <UserRound className="size-4" />
                                                            )}
                                                        </AvatarFallback>
                                                    </Avatar>
                                                    <span
                                                        className={cn(
                                                            'absolute -right-0.5 -bottom-0.5 grid size-5 place-items-center rounded-full text-white ring-2 ring-background',
                                                            isFacebook
                                                                ? 'bg-[#0866ff]'
                                                                : 'bg-[#b5246e]',
                                                        )}
                                                    >
                                                        <PlatformIcon className="size-3" />
                                                    </span>
                                                </span>
                                                <span className="grid min-w-0 flex-1 gap-0.5 wrap-anywhere">
                                                    <span>{label}</span>
                                                    {name && (
                                                        <span className="text-xs font-normal text-muted-foreground">
                                                            {isFacebook
                                                                ? name
                                                                : '@' + name}
                                                        </span>
                                                    )}
                                                </span>
                                                <Checkbox
                                                    checked={checked}
                                                    onCheckedChange={(next) =>
                                                        setData(
                                                            'platforms',
                                                            next
                                                                ? [
                                                                      ...data.platforms,
                                                                      key,
                                                                  ]
                                                                : data.platforms.filter(
                                                                      (item) =>
                                                                          item !==
                                                                          key,
                                                                  ),
                                                        )
                                                    }
                                                    disabled={isBusy}
                                                />
                                            </Label>
                                        );
                                    })}
                                </div>
                                <InputError
                                    message={errors.platforms || platformError}
                                />
                            </fieldset>
                            {slot && (
                                <div className="grid gap-1">
                                    <p className="flex items-center gap-2 rounded-md bg-muted p-2.5 text-xs">
                                        <CalendarDays
                                            className="size-4"
                                            aria-hidden="true"
                                        />{' '}
                                        {slot} WITA
                                    </p>
                                    <InputError message={errors.slot} />
                                </div>
                            )}
                            <div className="grid gap-2">
                                <Label htmlFor="content-title">
                                    Content title
                                </Label>
                                <Input
                                    id="content-title"
                                    placeholder="Enter a content title"
                                    required
                                    maxLength={120}
                                    value={data.title}
                                    onChange={(event) =>
                                        setData(
                                            'title',
                                            event.currentTarget.value,
                                        )
                                    }
                                    disabled={isBusy}
                                />
                                <InputError message={errors.title} />
                            </div>
                            <fieldset>
                                <legend className="mb-2 text-sm font-medium">
                                    Content type
                                </legend>
                                <div className="flex flex-wrap gap-2">
                                    {(
                                        Object.keys(formats) as ContentFormat[]
                                    ).map((format) => (
                                        <Button
                                            key={format}
                                            type="button"
                                            size="sm"
                                            variant={
                                                data.format === format
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            aria-pressed={
                                                data.format === format
                                            }
                                            disabled={isBusy}
                                            onClick={() => changeFormat(format)}
                                        >
                                            {formats[format].label}
                                        </Button>
                                    ))}
                                </div>
                                <InputError message={errors.format} />
                            </fieldset>
                            {data.format === 'story' ? (
                                <div className="grid gap-2">
                                    <Label htmlFor="content-link-label">
                                        Link label (optional)
                                    </Label>
                                    <Input
                                        id="content-link-label"
                                        maxLength={120}
                                        placeholder="Text to appear on the Story"
                                        value={data.link_label}
                                        onChange={(event) =>
                                            setData(
                                                'link_label',
                                                event.currentTarget.value,
                                            )
                                        }
                                        disabled={isBusy}
                                    />
                                    <InputError message={errors.link_label} />
                                </div>
                            ) : (
                                <div className="grid gap-2">
                                    <Label htmlFor="content-caption">
                                        Caption
                                    </Label>
                                    <Textarea
                                        id="content-caption"
                                        maxLength={2200}
                                        placeholder="Write your caption"
                                        value={data.caption}
                                        onChange={(event) =>
                                            setData(
                                                'caption',
                                                event.currentTarget.value,
                                            )
                                        }
                                        disabled={isBusy}
                                    />
                                    <InputError message={errors.caption} />
                                </div>
                            )}
                            <div className="grid min-w-0 gap-2">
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
                                    maxFiles={settings.multiple ? 10 : 1}
                                    required={!keepMedia}
                                    disabled={isBusy}
                                    files={data.media}
                                    previews={activeAssets}
                                    savedFiles={savedMedia}
                                    onRemoveSaved={(visibleIndex) => {
                                        const originalIndex =
                                            savedMediaEntries[visibleIndex]
                                                ?.index;
                                        if (originalIndex === undefined) return;
                                        setRemovedMediaIndexes((current) =>
                                            current.includes(originalIndex)
                                                ? current
                                                : [...current, originalIndex],
                                        );
                                    }}
                                    help={
                                        settings.help +
                                        ' Total upload limit is 48 MB.'
                                    }
                                    error={
                                        sizeError || errors.media || filesError
                                    }
                                    onFilesChange={(files) => {
                                        setData('media', files);
                                        setSizeError('');
                                    }}
                                />
                                {removedMediaIndexes.length > 0 &&
                                    draft?.format === data.format &&
                                    draft.media.length > 0 &&
                                    data.media.length === 0 && (
                                        <Button
                                            type="button"
                                            variant="link"
                                            size="sm"
                                            className="w-fit px-0"
                                            disabled={isBusy}
                                            onClick={() =>
                                                setRemovedMediaIndexes([])
                                            }
                                        >
                                            Restore saved media
                                        </Button>
                                    )}
                            </div>
                            {data.format === 'reels' && (
                                <div className="grid min-w-0 gap-2">
                                    <ClientDraftFileDrop
                                        id="content-cover"
                                        label="Cover image (optional)"
                                        accept={formats.feed.accept}
                                        disabled={isBusy}
                                        files={data.cover ? [data.cover] : []}
                                        previews={
                                            activeCover ? [activeCover] : []
                                        }
                                        savedFiles={
                                            savedCover ? [savedCover] : []
                                        }
                                        onRemoveSaved={() =>
                                            setData('remove_cover', true)
                                        }
                                        help="One JPEG, PNG, or WebP image, up to 8 MB."
                                        error={errors.cover}
                                        onFilesChange={(files) => {
                                            setData('cover', files[0] ?? null);
                                            setSizeError('');
                                        }}
                                    />
                                    {data.remove_cover &&
                                        draft?.coverUrl &&
                                        !data.cover && (
                                            <Button
                                                type="button"
                                                variant="link"
                                                size="sm"
                                                className="w-fit px-0"
                                                disabled={isBusy}
                                                onClick={() =>
                                                    setData(
                                                        'remove_cover',
                                                        false,
                                                    )
                                                }
                                            >
                                                Restore saved cover
                                            </Button>
                                        )}
                                </div>
                            )}
                            {data.format !== 'feed' && (
                                <div className="grid min-w-0 gap-2">
                                    <Label htmlFor="content-music">
                                        Music (optional)
                                    </Label>
                                    <Input
                                        id="content-music"
                                        type="file"
                                        accept=".mp3,.wav,audio/mpeg,audio/wav,audio/x-wav"
                                        aria-describedby="content-music-help"
                                        disabled={isBusy}
                                        onChange={(event) => {
                                            const file =
                                                event.currentTarget.files?.[0];
                                            if (!file) return;
                                            setData('music', file);
                                            form.clearErrors('music');
                                            setSizeError('');
                                            event.currentTarget.value = '';
                                        }}
                                    />
                                    <p
                                        id="content-music-help"
                                        className="text-xs text-muted-foreground"
                                    >
                                        MP3 or WAV, up to 8 MB. Music replaces
                                        the original video audio.
                                        {data.format === 'story' &&
                                            ' A photo with music becomes a 15-second video.'}
                                    </p>
                                    <InputError message={errors.music} />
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
                                                    disabled={isBusy}
                                                    onClick={() => {
                                                        setData((current) => ({
                                                            ...current,
                                                            music: null,
                                                            remove_music:
                                                                !!savedMusic,
                                                        }));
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
                                    {data.remove_music &&
                                        savedMusic &&
                                        !data.music && (
                                            <Button
                                                type="button"
                                                variant="link"
                                                size="sm"
                                                className="w-fit px-0"
                                                disabled={isBusy}
                                                onClick={() =>
                                                    setData(
                                                        'remove_music',
                                                        false,
                                                    )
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
                                key={data.format}
                                name={client.name}
                                format={data.format}
                                files={
                                    data.media.length > 0
                                        ? activeAssets
                                        : savedMedia
                                }
                                cover={
                                    activeCover?.url ?? savedCover?.url ?? null
                                }
                                text={
                                    data.format === 'story'
                                        ? data.link_label
                                        : data.caption
                                }
                            />
                        </div>
                    </div>
                    <DialogFooter className="flex-row flex-wrap justify-end border-t pt-3">
                        {isBusy && (
                            <p
                                role="status"
                                className="mr-auto self-center text-xs text-muted-foreground"
                            >
                                Uploading
                                {directUploading && directProgress !== null
                                    ? ' ' + directProgress + '%'
                                    : progress
                                      ? ' ' + progress.percentage + '%'
                                      : '…'}
                            </p>
                        )}
                        <DialogClose asChild>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={isBusy}
                            >
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            disabled={
                                isBusy ||
                                (!keepMedia && data.media.length === 0) ||
                                data.platforms.length === 0
                            }
                        >
                            {draft
                                ? 'Save changes'
                                : slot
                                  ? 'Schedule publish'
                                  : 'Save draft'}
                        </Button>
                    </DialogFooter>
                </form>
                <Dialog open={confirmClose} onOpenChange={setConfirmClose}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                {savingUnfinishedCaption
                                    ? 'Save this caption as a draft?'
                                    : 'Save your changes?'}
                            </DialogTitle>
                            <DialogDescription>
                                {savingUnfinishedCaption || (slot && !draft)
                                    ? 'You can save this as an unscheduled draft in Content.'
                                    : 'You can continue editing from the Content tab.'}
                                {hasInactiveChanges &&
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
                                    void saveDraft(true);
                                }}
                            >
                                Save as draft
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </DialogContent>
        </Dialog>
    );
}
