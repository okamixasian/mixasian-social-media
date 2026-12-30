import { useEffect, useState } from 'react';
import type { DraftForm } from '@/hooks/use-content-editor';
import { contentUpload } from '@/lib/content-upload';
import { musicPreparation } from '@/lib/music-preparation';
import type { SubmitPrepared } from '@/lib/music-preparation';
import type { ClientDraft } from '@/types/client-content';

export function useMusicPreparation(rows: DraftForm[], draft?: ClientDraft) {
    const [preparation] = useState(() => musicPreparation());
    const [upload] = useState(contentUpload);
    const [uploadStage, setUploadStage] = useState('');
    const [stage, setStage] = useState('');
    const [error, setError] = useState('');
    useEffect(
        () => () => {
            preparation.cancel();
            upload.dispose();
        },
        [preparation, upload],
    );
    useEffect(() => preparation.prune(rows, draft), [preparation, rows, draft]);

    return {
        stage,
        error,
        setError,
        cancel: () => {
            preparation.cancel();
            setStage('');
        },
        uploadStage,
        upload(
            post: Parameters<typeof upload.send>[0],
            handlers: Omit<
                Parameters<typeof upload.send>[1],
                'progress' | 'fail'
            >,
        ) {
            setError('');
            upload.send(post, {
                ...handlers,
                progress: setUploadStage,
                fail: setError,
            });
        },
        prepare(submit: SubmitPrepared) {
            setError('');
            void preparation.start(rows, draft, setStage, submit, setError);
        },
    };
}
