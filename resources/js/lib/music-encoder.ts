import type { FFmpeg } from '@ffmpeg/ffmpeg';

const photoSeconds = 15;
const maxBytes = 48 * 1024 * 1024;
type Stream = {
    codec_name: string;
    codec_type: string;
    duration: string;
    pix_fmt?: string;
    sample_rate?: string;
    channels?: number;
    width?: number;
    height?: number;
    avg_frame_rate?: string;
};

async function probe(
    engine: FFmpeg,
    input: string,
    format: string,
    signal?: AbortSignal,
) {
    const report = 'probe.json';
    const result = await engine.ffprobe(
        [
            '-v',
            'error',
            '-protocol_whitelist',
            'file',
            '-f',
            format,
            '-show_entries',
            'stream=codec_type,codec_name,duration,pix_fmt,width,height,avg_frame_rate,sample_rate,channels',
            '-of',
            'json',
            '-o',
            report,
            input,
        ],
        30_000,
        { signal },
    );
    if (result !== 0) throw new Error('Invalid media');
    const json = await engine.readFile(report, 'utf8', { signal });
    await engine.deleteFile(report, { signal });
    return (JSON.parse(String(json)).streams ?? []) as Stream[];
}

// Inputs are local to the worker. A still is already oriented and padded by Canvas.
export async function encodeMusicVideo(
    engine: FFmpeg,
    media: string,
    audio: string,
    photo: boolean,
    wav: boolean,
    stage: (label: string) => void,
    signal?: AbortSignal,
) {
    const audioFormat = wav ? 'wav' : 'mp3';
    let duration = photoSeconds;
    if (!photo) {
        stage('Memeriksa video…');
        const streams = await probe(engine, media, 'mov', signal);
        const video = streams.find(
            (s) =>
                s.codec_type === 'video' &&
                ['h264', 'hevc'].includes(s.codec_name),
        );
        duration = Number(video?.duration);
        if (
            !video ||
            !Number.isFinite(duration) ||
            duration <= 1024 / 48000 ||
            !['yuv420p', 'yuvj420p'].includes(video.pix_fmt ?? '')
        ) {
            throw new Error('Unsupported video');
        }
    }
    stage('Memeriksa musik…');
    const audioStreams = await probe(engine, audio, audioFormat, signal);
    const length = Number(
        audioStreams.find((stream) => stream.codec_type === 'audio')?.duration,
    );
    if (!Number.isFinite(length) || length <= 0)
        throw new Error('Invalid music');
    // Allow for MP3 priming/padding. Bound both the loop count and the output duration.
    const loops = length >= duration ? 0 : Math.ceil(duration / length);
    if (!Number.isSafeInteger(loops) || loops > 2147483647)
        throw new Error('Invalid duration');
    stage('Menambahkan musik…');
    const output = 'ready.mp4';
    const result = await engine.exec(
        [
            '-hide_banner',
            '-loglevel',
            'error',
            '-xerror',
            '-protocol_whitelist',
            'file',
            ...(photo
                ? ['-f', 'image2', '-pattern_type', 'none', '-framerate', '30']
                : ['-f', 'mov']),
            '-i',
            media,
            '-protocol_whitelist',
            'file',
            '-stream_loop',
            String(loops),
            '-f',
            audioFormat,
            '-i',
            audio,
            '-map',
            '0:V:0',
            '-map',
            '1:a:0',
            '-map_metadata',
            '-1',
            ...(photo
                ? [
                      '-vf',
                      'format=yuv420p,loop=loop=-1:size=1:start=0,setpts=N/(30*TB)',
                      '-c:v',
                      'libx264',
                      '-preset',
                      'ultrafast',
                      '-tune',
                      'stillimage',
                      '-threads',
                      '1',
                      '-pix_fmt',
                      'yuv420p',
                      '-r',
                      '30',
                  ]
                : ['-c:v', 'copy']),
            // Compensate for AAC priming without edit lists or shifting the
            // soundtrack by the decode delay of a copied video with B-frames.
            '-avoid_negative_ts',
            'disabled',
            '-af',
            'aresample=48000,atrim=end_sample=' +
                (Math.round(duration * 48000) - 1024) +
                ',asetpts=(N+1024)/SR/TB',
            '-c:a',
            'aac',
            '-b:a',
            '128k',
            '-ar',
            '48000',
            '-ac',
            '2',
            '-t',
            String(duration),
            '-fs',
            String(maxBytes),
            '-movflags',
            '+faststart',
            '-use_editlist',
            '0',
            output,
        ],
        300_000,
        { signal },
    );
    if (result !== 0) throw new Error('Encoding failed');

    stage('Menyelesaikan video…');
    const streams = await probe(engine, output, 'mov', signal);
    const video = streams.find((s) => s.codec_type === 'video');
    const music = streams.find((s) => s.codec_type === 'audio');
    if (
        !video ||
        !['h264', 'hevc'].includes(video.codec_name) ||
        !music ||
        music.codec_name !== 'aac' ||
        music.channels !== 2 ||
        music.sample_rate !== '48000' ||
        (photo &&
            (video.width !== 720 ||
                video.height !== 1280 ||
                video.avg_frame_rate !== '30/1' ||
                video.pix_fmt !== 'yuv420p')) ||
        ![video, music].every(
            (s) =>
                Math.abs(Number(s.duration) - duration) < (photo ? 0.001 : 0.1),
        )
    ) {
        throw new Error('Invalid video');
    }
    const bytes = await engine.readFile(output, 'binary', { signal });
    if (
        typeof bytes === 'string' ||
        bytes.length < 12 ||
        bytes.length > maxBytes ||
        String.fromCharCode(...bytes.subarray(4, 8)) !== 'ftyp'
    ) {
        throw new Error('Invalid output size');
    }
    return new File([bytes as Uint8Array<ArrayBuffer>], 'music.mp4', {
        type: 'video/mp4',
    });
}
