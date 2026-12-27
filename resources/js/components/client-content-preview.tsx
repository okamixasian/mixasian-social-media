import { ChevronLeft, ChevronRight, Image, Play } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { ContentAsset, ContentFormat } from '@/types/client-content';
import { formats } from '@/types/client-content';

export function ClientContentPreview({
    name,
    format,
    files,
    cover,
    text,
}: {
    name: string;
    format: ContentFormat;
    files: ContentAsset[];
    cover: string | null;
    text: string | null;
}) {
    return (
        <section
            aria-label="Post preview"
            className="min-w-0 overflow-hidden rounded-lg border bg-card"
        >
            <header className="flex flex-wrap items-center justify-between gap-2 border-b p-3">
                <p className="min-w-0 text-sm font-semibold wrap-anywhere">
                    {name}
                </p>
                <Badge variant="outline">
                    {formats[format].label} ·{' '}
                    {format === 'feed' ? '1:1' : '9:16'}
                </Badge>
            </header>
            <div className="p-3">
                <ClientContentMedia
                    format={format}
                    files={files}
                    cover={cover}
                />
                {text && (
                    <p className="mt-3 text-sm wrap-anywhere whitespace-pre-wrap text-muted-foreground">
                        {text}
                    </p>
                )}
            </div>
        </section>
    );
}

export function ClientContentMedia({
    format,
    files,
    cover,
    layout = 'preview',
}: {
    format: ContentFormat;
    files: ContentAsset[];
    cover: string | null;
    layout?: 'preview' | 'thumbnail' | 'detail';
}) {
    const [selected, setSelected] = useState(0);
    const thumbnail = layout === 'thumbnail';
    const detail = layout === 'detail';
    const index = !thumbnail && selected < files.length ? selected : 0;
    const file = files[index];
    const thumbnailCover = thumbnail ? cover : null;
    const imageUrl = thumbnailCover ?? file?.url ?? cover;
    const mediaClassName = detail
        ? 'block h-auto w-auto max-h-[min(48dvh,24rem)] max-w-full object-contain min-[821px]:max-h-[min(62dvh,40rem)]'
        : cn(
              'absolute inset-0 size-full',
              thumbnail ? 'object-cover' : 'object-contain',
          );

    return (
        <>
            <div
                aria-hidden={thumbnail || undefined}
                className={cn(
                    'relative mx-auto grid w-full place-items-center overflow-hidden rounded-md bg-muted',
                    {
                        'min-h-36': detail,
                        'aspect-square': thumbnail && format === 'feed',
                        'aspect-[4/5]': thumbnail && format !== 'feed',
                        'aspect-square max-w-80':
                            !detail && !thumbnail && format === 'feed',
                        'aspect-[9/16] max-w-40':
                            !detail && !thumbnail && format !== 'feed',
                    },
                )}
            >
                {file?.video && !thumbnailCover ? (
                    <video
                        key={file.url + ':' + (cover ?? '')}
                        src={thumbnail ? file.url + '#t=0.1' : file.url}
                        poster={cover ?? undefined}
                        controls={!thumbnail}
                        playsInline
                        preload="metadata"
                        onEnded={
                            !thumbnail && format === 'reels' && cover
                                ? (event) => event.currentTarget.load()
                                : undefined
                        }
                        aria-label={thumbnail ? undefined : file.name}
                        className={mediaClassName}
                    />
                ) : imageUrl ? (
                    <img
                        src={imageUrl}
                        alt={thumbnail ? '' : (file?.name ?? 'Reels cover')}
                        loading={thumbnail ? 'lazy' : undefined}
                        decoding="async"
                        className={mediaClassName}
                    />
                ) : (
                    <div
                        className={cn(
                            'grid justify-items-center text-center text-muted-foreground',
                            thumbnail
                                ? 'gap-1 p-1 text-[10px] leading-tight'
                                : 'gap-2 p-4 text-sm',
                        )}
                    >
                        <Image
                            className={thumbnail ? 'size-4' : 'size-6'}
                            aria-hidden="true"
                        />
                        {thumbnail ? 'No media' : 'Add media to preview'}
                    </div>
                )}
                {thumbnail && file?.video && (
                    <span className="absolute right-2 bottom-2 grid size-7 place-items-center rounded-full bg-black/65 text-white">
                        <Play
                            className="size-3.5 fill-current"
                            aria-hidden="true"
                        />
                    </span>
                )}
            </div>
            {!thumbnail && files.length > 1 && (
                <div className="mt-2 flex items-center justify-center gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label="Previous attachment"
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
                        aria-label="Next attachment"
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
