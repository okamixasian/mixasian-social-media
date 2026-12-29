import { ScanLine } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import InputError from '@/components/input-error';

type PickerProps = {
    src: string;
    disabled: boolean;
    remainingBytes: number;
    onChoose: (file: File) => void;
};

export function ReelFramePicker({ disabled, ...props }: PickerProps) {
    const [open, setOpen] = useState(false);
    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="w-fit"
                    disabled={disabled}
                >
                    <ScanLine aria-hidden="true" /> Choose from video
                </Button>
            </DialogTrigger>
            {open && (
                <FrameDialog
                    {...props}
                    onChoose={(file) => {
                        props.onChoose(file);
                        setOpen(false);
                    }}
                />
            )}
        </Dialog>
    );
}

function timestamp(seconds: number) {
    const pad = (n: number) => String(Math.floor(n)).padStart(2, '0');
    return pad(seconds / 60) + ':' + pad(seconds % 60);
}

function capture(video: HTMLVideoElement) {
    const canvas = document.createElement('canvas');
    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;
    const context = canvas.getContext('2d');
    if (!context) throw new Error('Canvas unavailable');
    context.drawImage(video, 0, 0);
    return new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, 'image/jpeg', 0.92),
    );
}

function hasFrame(video: HTMLVideoElement) {
    return (
        !video.error &&
        !video.seeking &&
        video.readyState >= HTMLMediaElement.HAVE_CURRENT_DATA &&
        video.videoWidth > 0 &&
        video.videoHeight > 0 &&
        Number.isFinite(video.duration) &&
        video.duration > 0
    );
}

function FrameDialog({
    src,
    remainingBytes,
    onChoose,
}: Omit<PickerProps, 'disabled'>) {
    const videoRef = useRef<HTMLVideoElement>(null);
    const [duration, setDuration] = useState(0);
    const [position, setPosition] = useState(0);
    const [status, setStatus] = useState<
        'loading' | 'seeking' | 'ready' | 'processing' | 'failed'
    >('loading');
    const [error, setError] = useState('');
    const busy = status === 'processing';
    const canSeek = duration > 0 && !busy && status !== 'failed';

    function ready(video: HTMLVideoElement) {
        if (hasFrame(video)) {
            setStatus((previous) =>
                previous === 'processing' ? previous : 'ready',
            );
        }
    }

    function seek(time: number) {
        const video = videoRef.current;
        if (!video || !canSeek) return;
        video.pause();
        setError('');
        setPosition(time);
        setStatus('seeking');
        // The exact end can be past the last decodable frame.
        video.currentTime = Math.min(time, Math.max(0, duration - 0.01));
    }

    async function useFrame() {
        const video = videoRef.current;
        if (!video || status !== 'ready' || !hasFrame(video)) return;
        setError('');
        setStatus('processing');
        try {
            const frame = await capture(video);
            // Closing the dialog or replacing the source unmounts this video.
            if (videoRef.current !== video || video.error) return;
            if (!frame || frame.type !== 'image/jpeg')
                throw new Error('JPEG unavailable');
            if (frame.size > 8 * 1024 * 1024) {
                setError(
                    'This frame exceeds 8 MB. Choose another frame or upload a smaller cover.',
                );
            } else if (frame.size > remainingBytes) {
                setError(
                    'The total upload must be 48 MB or smaller. Choose a smaller cover or video.',
                );
            } else {
                onChoose(
                    new File([frame], 'reel-cover.jpg', { type: 'image/jpeg' }),
                );
                return;
            }
        } catch {
            if (videoRef.current !== video) return;
            setError(
                'Could not capture this frame. Try another position or upload a cover image.',
            );
        }
        setStatus('ready');
    }

    return (
        <DialogContent className="max-h-[94dvh] gap-3 overflow-y-auto p-4 sm:max-w-xl sm:p-6">
            <DialogHeader className="pr-8 text-left">
                <DialogTitle>Choose from video</DialogTitle>
                <DialogDescription>
                    Drag the timeline or use the arrow keys to choose your Reels
                    cover.
                </DialogDescription>
            </DialogHeader>
            <video
                crossOrigin="anonymous"
                src={src}
                ref={videoRef}
                muted
                playsInline
                preload="auto"
                aria-label="Cover preview"
                className="h-[min(50dvh,30rem)] w-full rounded-lg bg-black object-contain"
                onLoadedMetadata={({ currentTarget: video }) => {
                    if (
                        !Number.isFinite(video.duration) ||
                        video.duration <= 0
                    ) {
                        setStatus('failed');
                        return;
                    }
                    setDuration(video.duration);
                    ready(video);
                }}
                onLoadedData={({ currentTarget }) => ready(currentTarget)}
                onSeeked={({ currentTarget }) => ready(currentTarget)}
                onCanPlay={({ currentTarget }) => ready(currentTarget)}
                onError={() => setStatus('failed')}
            />
            <div className="grid min-w-0">
                <div className="flex items-center justify-between gap-2 text-sm tabular-nums">
                    <span role="status" className="text-muted-foreground">
                        {status === 'loading' && 'Loading video…'}
                        {status === 'seeking' && 'Seeking…'}
                        {busy && 'Creating cover…'}
                        {status === 'ready' && 'Timeline'}
                    </span>
                    <span>
                        {timestamp(position)} / {timestamp(duration)}
                    </span>
                </div>
                <input
                    type="range"
                    min={0}
                    max={Math.ceil(duration * 100)}
                    step={1}
                    aria-label="Video timeline"
                    aria-valuetext={timestamp(position)}
                    className="h-11 w-full min-w-0 cursor-pointer touch-pan-y accent-primary disabled:cursor-default"
                    disabled={!canSeek}
                    value={Math.round(position * 100)}
                    onChange={(event) =>
                        seek(
                            Math.min(
                                duration,
                                event.currentTarget.valueAsNumber / 100,
                            ),
                        )
                    }
                />
                <InputError
                    role="alert"
                    message={
                        status === 'failed'
                            ? 'Could not load this video. Try another MP4 or upload a cover image.'
                            : error
                    }
                />
            </div>
            <DialogFooter className="flex-row justify-end">
                <DialogClose asChild>
                    <Button type="button" variant="outline">
                        Cancel
                    </Button>
                </DialogClose>
                <Button
                    type="button"
                    disabled={status !== 'ready'}
                    onClick={useFrame}
                >
                    Use this frame
                </Button>
            </DialogFooter>
        </DialogContent>
    );
}
