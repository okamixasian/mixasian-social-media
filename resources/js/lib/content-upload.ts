import type { VisitCallbacks } from '@inertiajs/core';

type UploadEvents = Pick<
    VisitCallbacks,
    | 'onCancelToken'
    | 'onProgress'
    | 'onSuccess'
    | 'onError'
    | 'onCancel'
    | 'onFinish'
    | 'onHttpException'
    | 'onNetworkError'
>;
type Handlers = Partial<Pick<UploadEvents, 'onSuccess' | 'onError'>> & {
    finish: () => void;
    progress: (label: string) => void;
    fail: (message: string) => void;
    destination: 'Content' | 'Schedule';
};

// A slow upload may progress for longer. Only time out a stalled transfer or server response.
const inactivityLimit = 5 * 60 * 1000;

export function contentUpload() {
    let dispose: (() => void) | undefined;

    function send(post: (events: UploadEvents) => void, handlers: Handlers) {
        if (dispose) return;
        const check = 'Check ' + handlers.destination + ' before retrying.';
        let cancel: (() => void) | undefined;
        let timer: ReturnType<typeof setTimeout>;
        let lastBytes = 0;
        let answered = false;
        let ended = false;
        const end = (unmount = false) => {
            if (ended) return;
            ended = true;
            clearTimeout(timer);
            dispose = undefined;
            if (!unmount) {
                handlers.progress('');
                handlers.finish();
            }
        };
        const fail = (message: string) => {
            if (ended || answered) return;
            answered = true;
            handlers.fail(message);
        };
        const watch = () => {
            clearTimeout(timer);
            timer = setTimeout(() => {
                fail('The upload or server response timed out. ' + check);
                end();
                cancel?.();
            }, inactivityLimit);
        };
        dispose = () => {
            end(true);
            cancel?.();
        };
        handlers.progress('Uploading…');
        watch();
        try {
            post({
                onCancelToken: (token) => {
                    cancel = token.cancel;
                },
                onProgress: (event) => {
                    if (
                        ended ||
                        answered ||
                        !event ||
                        event.loaded <= lastBytes
                    )
                        return;
                    lastBytes = event.loaded;
                    watch();
                    handlers.progress(
                        !event.total
                            ? 'Uploading…'
                            : event.loaded >= event.total
                              ? 'Saving content…'
                              : 'Uploading… ' +
                                Math.floor((event.loaded * 100) / event.total) +
                                '%',
                    );
                },
                onSuccess: (page) => {
                    if (ended || answered) return;
                    answered = true;
                    return handlers.onSuccess?.(page);
                },
                onError: (errors) => {
                    if (ended || answered) return;
                    answered = true;
                    handlers.onError?.(errors);
                },
                onCancel: () => fail('Upload interrupted. ' + check),
                onHttpException: ({ status }) => {
                    switch (status) {
                        case 413:
                            fail(
                                'The upload exceeds the server limit. Use smaller files.',
                            );
                            break;
                        case 419:
                            fail(
                                'Your session expired. Sign in again before retrying.',
                            );
                            break;
                        case 422:
                            fail(
                                'The server rejected the upload. Check your files and form fields.',
                            );
                            break;
                        default:
                            fail(
                                'Unexpected server response (' +
                                    status +
                                    '). ' +
                                    check,
                            );
                    }
                    return false;
                },
                onNetworkError: () => {
                    fail('Connection lost. ' + check);
                    return false;
                },
                onFinish: () => {
                    fail('Unable to confirm the upload. ' + check);
                    end();
                },
            });
            // A standard Inertia POST supplies its token synchronously. A vetoed
            // before event returns without starting the request or calling onFinish.
            if (!cancel && !ended) {
                fail('The upload did not start. Please try again.');
                end();
            }
        } catch (error) {
            if (import.meta.env?.DEV)
                console.warn(
                    'Upload setup failed',
                    error instanceof Error ? error.name : 'unknown',
                );
            fail(
                cancel
                    ? 'Upload interrupted. ' + check
                    : 'The upload did not start. Please try again.',
            );
            end();
            cancel?.();
        }
    }
    return { send, dispose: () => dispose?.() };
}
