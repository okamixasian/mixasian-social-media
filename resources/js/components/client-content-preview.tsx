import {
    ChevronLeft,
    ChevronRight,
    Facebook,
    Forward,
    Heart,
    Image,
    Instagram,
    MessageCircle,
    Play,
    Send,
    ThumbsUp,
} from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';
import { PublishingAccountAvatar } from '@/components/publishing-account-avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type {
    ClientPlatform,
    ContentAsset,
    ContentFormat,
    MetaProfilePictures,
    MetaSummary,
} from '@/types/client-content';
import { formats, platforms } from '@/types/client-content';

export function ClientContentPreview({
    clientName,
    connection,
    accountPictures,
    destinations,
    format,
    files,
    cover,
    text,
}: {
    clientName: string;
    connection: MetaSummary | null;
    accountPictures?: MetaProfilePictures | null;
    destinations: ClientPlatform[];
    format: ContentFormat;
    files: ContentAsset[];
    cover: string | null;
    text: string | null;
}) {
    const [preferred, setPreferred] = useState<ClientPlatform>('facebook');
    const platform = destinations.includes(preferred)
        ? preferred
        : destinations[0];

    if (!platform) {
        return (
            <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                Pilih platform untuk melihat pratinjau.
            </p>
        );
    }

    const facebook = platform === 'facebook';
    const ReactionIcon = facebook ? ThumbsUp : Heart;
    const ShareIcon = facebook ? Forward : Send;
    const username = connection?.instagram_username;
    const account = facebook ? connection?.facebook_page_name : username;
    const name = !facebook && username ? '@' + username : account || clientName;
    const choices = platforms.filter(({ key }) => destinations.includes(key));
    const caption =
        format === 'story' ? null : (
            <PreviewCaption
                text={text}
                username={facebook ? undefined : username}
            />
        );

    return (
        <section aria-label="Post preview" className="grid min-w-0 gap-3">
            <div
                role="group"
                aria-label="Preview platform"
                className="flex flex-wrap gap-1 rounded-lg bg-muted p-1"
            >
                {choices.map(({ key, label }) => {
                    const Icon = key === 'facebook' ? Facebook : Instagram;
                    return (
                        <Button
                            key={key}
                            type="button"
                            size="sm"
                            variant={key === platform ? 'outline' : 'ghost'}
                            className="flex-1"
                            aria-pressed={key === platform}
                            onClick={() => setPreferred(key)}
                        >
                            <Icon aria-hidden="true" />
                            {label}
                        </Button>
                    );
                })}
            </div>

            <article className="min-w-0 overflow-hidden rounded-lg border bg-card">
                <header className="flex items-center gap-2.5 p-3">
                    <PublishingAccountAvatar
                        platform={platform}
                        name={account || clientName}
                        pictures={accountPictures}
                    />
                    <div className="min-w-0 flex-1">
                        <p className="truncate text-sm font-semibold">{name}</p>
                        <p className="text-xs text-muted-foreground">
                            {formats[format].label} ·{' '}
                            {format === 'feed' ? '1:1' : '9:16'}
                        </p>
                    </div>
                    <Badge variant="outline">
                        {facebook ? 'Facebook' : 'Instagram'}
                    </Badge>
                </header>

                {facebook && caption && (
                    <div className="px-3 pb-3">{caption}</div>
                )}

                <div className="px-3">
                    <ClientContentMedia
                        format={format}
                        files={files}
                        cover={cover}
                        facebookGrid={facebook && format === 'feed'}
                    />
                </div>

                {format !== 'story' && (
                    <div
                        aria-hidden="true"
                        className="flex items-center gap-4 px-3 py-2.5 text-muted-foreground"
                    >
                        <ReactionIcon className="size-4" />
                        <MessageCircle className="size-4" />
                        <ShareIcon className="size-4" />
                    </div>
                )}

                {!facebook && caption && (
                    <div className="px-3 pb-3">{caption}</div>
                )}
                {format === 'story' && text?.trim() && (
                    <p className="p-3 text-sm wrap-anywhere text-muted-foreground">
                        {text}
                    </p>
                )}
            </article>
        </section>
    );
}

function PreviewPhotos({
    files,
    index,
    grid,
}: {
    files: ContentAsset[];
    index: number;
    grid: boolean;
}) {
    const visible = grid ? files.slice(0, 4) : [files[index]];

    return (
        <div
            className={cn(
                'grid size-full gap-0.5',
                grid ? 'grid-cols-2 grid-rows-2' : 'grid-cols-1 grid-rows-1',
            )}
        >
            {visible.map((file, position) => (
                <div
                    key={file.url + ':' + position}
                    className={cn(
                        'relative min-h-0 min-w-0 overflow-hidden bg-muted',
                        grid && visible.length === 2 && 'row-span-2',
                        grid &&
                            visible.length === 3 &&
                            position === 0 &&
                            'row-span-2',
                    )}
                >
                    <img
                        className={cn(
                            'absolute inset-0 size-full',
                            grid ? 'object-cover' : 'object-contain',
                        )}
                        src={file.url}
                        alt={file.name}
                        loading="lazy"
                    />
                    {grid && position === 3 && files.length > 4 && (
                        <span className="absolute inset-0 grid place-items-center bg-black/55 text-2xl font-semibold text-white">
                            +{files.length - 4}
                        </span>
                    )}
                </div>
            ))}
        </div>
    );
}

function PreviewCaption({
    text,
    username,
}: {
    text: string | null;
    username?: string;
}) {
    const paragraph = useRef<HTMLParagraphElement>(null);
    const [expanded, setExpanded] = useState(false);
    const [overflow, setOverflow] = useState(false);
    const hasText = !!text?.trim();

    useLayoutEffect(() => {
        const node = paragraph.current;
        if (!node) return;

        const measure = () => {
            const limit = 4 * parseFloat(getComputedStyle(node).lineHeight);
            const clipped = node.scrollHeight > limit + 1;
            setOverflow(clipped);
            if (!clipped) setExpanded(false);
        };
        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(node);
        return () => observer.disconnect();
    }, [text, username]);

    return (
        <div className="min-w-0 text-sm">
            <p
                ref={paragraph}
                className={cn(
                    'leading-5 wrap-anywhere whitespace-pre-wrap',
                    !expanded && 'line-clamp-4',
                    !hasText && 'text-muted-foreground',
                )}
            >
                {hasText && username && (
                    <strong className="font-semibold">{username} </strong>
                )}
                {hasText ? text : 'Tulis caption…'}
            </p>
            {hasText && overflow && (
                <Button
                    type="button"
                    variant="link"
                    aria-expanded={expanded}
                    className="h-auto p-0 text-muted-foreground"
                    onClick={() => setExpanded(!expanded)}
                >
                    {expanded ? 'Lihat lebih sedikit' : 'Lihat selengkapnya'}
                </Button>
            )}
        </div>
    );
}

export function ClientContentMedia({
    format,
    files,
    cover,
    layout = 'preview',
    className,
    facebookGrid = false,
}: {
    format: ContentFormat;
    files: ContentAsset[];
    cover: string | null;
    layout?: 'preview' | 'thumbnail' | 'detail' | 'calendar';
    className?: string;
    facebookGrid?: boolean;
}) {
    const [selected, setSelected] = useState(0);
    const [failedUrl, setFailedUrl] = useState<string | null>(null);
    const thumbnail = layout === 'thumbnail';
    const calendar = layout === 'calendar';
    const detail = layout === 'detail';
    const index =
        !thumbnail && !calendar && selected < files.length ? selected : 0;
    const file = files[index];
    const thumbnailCover = thumbnail || calendar ? cover : null;
    const imageUrl = thumbnailCover ?? file?.url ?? cover;
    const showImage = imageUrl && failedUrl !== imageUrl;
    const mediaClassName = detail
        ? 'block h-auto w-auto max-h-[min(48dvh,24rem)] max-w-full object-contain min-[821px]:max-h-[min(62dvh,40rem)]'
        : cn(
              'absolute inset-0 size-full',
              thumbnail || calendar ? 'object-cover' : 'object-contain',
          );

    return (
        <>
            <div
                aria-hidden={thumbnail || calendar || undefined}
                className={cn(
                    'relative mx-auto grid w-full place-items-center overflow-hidden rounded-md bg-muted',
                    {
                        'min-h-36 grid-cols-1 min-[821px]:min-h-0 min-[821px]:grid-rows-1':
                            detail,
                        'aspect-square':
                            calendar || (!detail && format === 'feed'),
                        'aspect-[4/5]':
                            layout === 'thumbnail' && format !== 'feed',
                        'aspect-[9/16] max-w-[min(18rem,32dvh)]':
                            !detail &&
                            !thumbnail &&
                            !calendar &&
                            format !== 'feed',
                    },
                    className,
                )}
            >
                {layout === 'preview' &&
                format === 'feed' &&
                files.length > 1 ? (
                    <PreviewPhotos
                        files={files}
                        index={index}
                        grid={facebookGrid}
                    />
                ) : file?.video && !thumbnailCover && showImage ? (
                    <video
                        key={file.url + ':' + (cover ?? '')}
                        src={
                            thumbnail || calendar
                                ? file.url + '#t=0.1'
                                : file.url
                        }
                        poster={cover ?? undefined}
                        controls={!thumbnail && !calendar}
                        playsInline
                        preload="metadata"
                        onError={() => setFailedUrl(imageUrl)}
                        onEnded={
                            !thumbnail &&
                            !calendar &&
                            format === 'reels' &&
                            cover
                                ? (event) => event.currentTarget.load()
                                : undefined
                        }
                        aria-label={
                            thumbnail || calendar ? undefined : file.name
                        }
                        className={mediaClassName}
                    />
                ) : showImage ? (
                    <img
                        src={imageUrl}
                        alt={
                            thumbnail || calendar
                                ? ''
                                : (file?.name ?? 'Reels cover')
                        }
                        loading={thumbnail || calendar ? 'lazy' : undefined}
                        decoding="async"
                        onError={() => setFailedUrl(imageUrl)}
                        className={mediaClassName}
                    />
                ) : (
                    <div
                        className={cn(
                            'grid justify-items-center text-center text-muted-foreground',
                            thumbnail || calendar
                                ? 'gap-1 p-1 text-[10px] leading-tight'
                                : 'gap-2 p-4 text-sm',
                        )}
                    >
                        <Image
                            className={
                                thumbnail || calendar ? 'size-4' : 'size-6'
                            }
                            aria-hidden="true"
                        />
                        {thumbnail || calendar
                            ? 'No media'
                            : 'Tambahkan media untuk pratinjau'}
                    </div>
                )}
                {(thumbnail || calendar) && file?.video && (
                    <span className="absolute right-2 bottom-2 grid size-7 place-items-center rounded-full bg-black/65 text-white">
                        <Play
                            className="size-3.5 fill-current"
                            aria-hidden="true"
                        />
                    </span>
                )}
            </div>
            {!thumbnail && !calendar && !facebookGrid && files.length > 1 && (
                <div className="mt-2 flex items-center justify-center gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label="Lampiran sebelumnya"
                        disabled={index === 0}
                        onClick={() => setSelected(index - 1)}
                    >
                        <ChevronLeft />
                    </Button>
                    <span
                        aria-live="polite"
                        className="text-xs text-muted-foreground"
                    >
                        {index + 1} / {files.length}
                    </span>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label="Lampiran berikutnya"
                        disabled={index === files.length - 1}
                        onClick={() => setSelected(index + 1)}
                    >
                        <ChevronRight />
                    </Button>
                </div>
            )}
        </>
    );
}
