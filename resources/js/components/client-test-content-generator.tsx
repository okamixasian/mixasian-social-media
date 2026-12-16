import { Link, router, useHttp } from '@inertiajs/react';
import {
    CalendarDays,
    CheckCircle2,
    FlaskConical,
    Plus,
    Upload,
    X,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { clientScheduleHref } from '@/components/client-schedule-navigation';
import InputError from '@/components/input-error';
import {
    TestContentPreview,
    testDateLabel,
} from '@/components/test-content-preview';
import type { TestPreview, TestRow } from '@/components/test-content-preview';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { show } from '@/routes/clients';
import { preview, store } from '@/routes/clients/test-content';
import { formats } from '@/types/client-content';
import type {
    ClientSummary,
    ContentFormat,
    TestGeneratorSettings,
} from '@/types/client-content';

type Props = { client: ClientSummary; settings: TestGeneratorSettings };
type Created = {
    status: 'draft' | 'scheduled';
    id: number;
    title: string;
    slot: string | null;
};
type PreviewResponse = { slots: string[]; items: Omit<TestRow, 'target'>[] };
const types = Object.keys(formats) as ContentFormat[];

function MediaChoice({
    format,
    file,
    onChange,
    disabled,
}: {
    format: ContentFormat;
    file?: File;
    onChange: (file?: File) => void;
    disabled: boolean;
}) {
    const input = useRef<HTMLInputElement>(null);
    const { label, accept } = formats[format];
    return (
        <div className="flex min-w-0 items-center gap-1">
            <Input
                className="hidden"
                type="file"
                ref={input}
                accept={accept}
                aria-label={label + ' file'}
                disabled={disabled}
                onChange={(event) => {
                    const next = event.target.files?.[0];
                    if (next) onChange(next);
                    event.target.value = '';
                }}
            />
            <Button
                type="button"
                variant="outline"
                size="sm"
                className="min-w-0 flex-1 justify-start"
                disabled={disabled}
                aria-label={'Choose ' + label + ' media'}
                onClick={() => input.current?.click()}
            >
                <Upload />
                <span className="truncate">
                    {file?.name ??
                        (format === 'reels' ? 'Sample MP4' : 'Sample JPEG')}
                </span>
            </Button>
            {file && (
                <Button
                    variant="ghost"
                    type="button"
                    size="icon"
                    disabled={disabled}
                    aria-label={'Use sample for ' + label}
                    onClick={() => onChange()}
                >
                    <X />
                </Button>
            )}
        </div>
    );
}

type SetupData = {
    start: string;
    end: string;
    mode: string;
    times: string[];
} & Record<ContentFormat, string>;
type BatchMedia = Partial<Record<ContentFormat, File>>;

function BatchSetup({
    settings,
    data,
    media,
    count,
    disabled,
    onChange,
    onTimes,
    onFile,
    onPreview,
}: {
    settings: TestGeneratorSettings;
    data: SetupData;
    media: BatchMedia;
    count: number;
    disabled: boolean;
    onTimes: (times: string[]) => void;
    onChange: (field: Exclude<keyof SetupData, 'times'>, value: string) => void;
    onFile: (format: ContentFormat, file?: File) => void;
    onPreview: () => void;
}) {
    const once = data.mode === 'once';
    const duplicateTimes = new Set(data.times).size !== data.times.length;
    return (
        <form
            id="test-content-setup"
            className="grid min-w-0 gap-5"
            onSubmit={(event) => {
                event.preventDefault();
                onPreview();
            }}
        >
            <fieldset disabled={disabled} className="grid min-w-0 gap-3">
                <legend className="mb-1 text-sm font-semibold">
                    Content and media
                </legend>
                <p className="text-xs leading-relaxed text-muted-foreground">
                    Use the samples or upload one file per format. Each item
                    gets a copy. Images up to 8 MB, up to 48 MB in total.
                </p>
                <div className="grid min-w-0 gap-3 sm:grid-cols-3">
                    {types.map((format) => (
                        <div
                            key={format}
                            className="grid min-w-0 gap-3 rounded-lg border bg-card p-3"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <Label htmlFor={'test-' + format}>
                                    {formats[format].label}
                                </Label>
                                <Input
                                    id={'test-' + format}
                                    type="number"
                                    className="w-20"
                                    required
                                    min={0}
                                    max={settings.maxItems}
                                    value={data[format]}
                                    onChange={(event) =>
                                        onChange(format, event.target.value)
                                    }
                                />
                            </div>
                            <MediaChoice
                                format={format}
                                file={media[format]}
                                disabled={!Number(data[format]) || disabled}
                                onChange={(file) => onFile(format, file)}
                            />
                        </div>
                    ))}
                </div>
                <p className="text-xs text-muted-foreground" aria-live="polite">
                    {count} of {settings.maxItems} items
                </p>
            </fieldset>
            <fieldset disabled={disabled} className="grid min-w-0 gap-3">
                <legend className="mb-1 text-sm font-semibold">
                    Proposed times · WITA
                </legend>
                <div
                    className="flex w-fit flex-wrap gap-1 rounded-lg bg-muted p-1"
                    role="group"
                    aria-label="Slot source"
                >
                    {(['once', 'weekly'] as const).map((mode) => (
                        <Button
                            key={mode}
                            size="sm"
                            type="button"
                            variant={data.mode === mode ? 'outline' : 'ghost'}
                            aria-pressed={data.mode === mode}
                            onClick={() => onChange('mode', mode)}
                        >
                            {mode === 'once'
                                ? 'One-time slots'
                                : 'Weekly schedule'}
                        </Button>
                    ))}
                </div>
                {once ? (
                    <p className="text-xs leading-relaxed text-muted-foreground">
                        Use these times each day until all items have a slot.
                        Past and occupied times are skipped. Weekly schedule
                        stays unchanged.
                    </p>
                ) : (
                    <p className="text-xs leading-relaxed text-muted-foreground">
                        Select up to {settings.maxDays} days. The preview fills
                        free slots in order. You can change or clear them before
                        saving.
                    </p>
                )}
                <div className="grid min-w-0 gap-3 sm:grid-cols-2">
                    {(['start', 'end'] as const)
                        .filter((key) => !once || key === 'start')
                        .map((key) => (
                            <div className="grid min-w-0 gap-2" key={key}>
                                <Label htmlFor={'test-' + key}>
                                    {key === 'start'
                                        ? 'Start date'
                                        : 'End date'}
                                </Label>
                                <Input
                                    id={'test-' + key}
                                    type="date"
                                    required
                                    min={
                                        key === 'start'
                                            ? settings.today
                                            : data.start
                                    }
                                    value={data[key]}
                                    onChange={(event) =>
                                        onChange(key, event.target.value)
                                    }
                                />
                            </div>
                        ))}
                </div>
                {once && (
                    <>
                        <div className="flex items-center justify-between gap-2">
                            <span className="text-sm font-medium">
                                Times (WITA)
                            </span>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={data.times.length >= 24}
                                onClick={() => onTimes([...data.times, ''])}
                            >
                                <Plus />
                                Add time
                            </Button>
                        </div>
                        <div className="grid min-w-0 gap-2 sm:grid-cols-3">
                            {data.times.map((time, i) => (
                                <div
                                    key={i}
                                    className="flex min-w-0 items-center gap-1"
                                >
                                    <Input
                                        type="time"
                                        aria-label={'WITA time ' + (i + 1)}
                                        value={time}
                                        required
                                        onChange={(e) =>
                                            onTimes(
                                                data.times.map((v, j) =>
                                                    j === i
                                                        ? e.target.value
                                                        : v,
                                                ),
                                            )
                                        }
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label={'Remove time ' + (i + 1)}
                                        disabled={data.times.length === 1}
                                        onClick={() =>
                                            onTimes(
                                                data.times.filter(
                                                    (_, j) => j !== i,
                                                ),
                                            )
                                        }
                                    >
                                        <X />
                                    </Button>
                                </div>
                            ))}
                        </div>
                        {duplicateTimes && (
                            <InputError message="Choose a different time for each slot." />
                        )}
                    </>
                )}
            </fieldset>
        </form>
    );
}

function BatchResults({
    created,
    clientId,
}: {
    created: Created[];
    clientId: number;
}) {
    return (
        <div className="grid min-w-0 gap-3">
            <p
                className="flex items-center gap-2 text-sm font-medium"
                role="status"
            >
                <CheckCircle2 className="size-5 text-emerald-600" />
                {created.length} {created.length === 1 ? 'item' : 'items'} saved
            </p>
            <p className="text-sm text-muted-foreground">
                Open a title to review the content or a time to see it in
                Schedule.
            </p>
            <ul className="divide-y rounded-lg border bg-card">
                {created.map(({ id, title, slot, status }) => (
                    <li
                        key={id}
                        className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm"
                    >
                        <Link
                            className="font-medium hover:underline"
                            href={show(clientId, {
                                query: { tab: 'content', preview: id },
                            })}
                        >
                            {title}
                        </Link>
                        {status === 'scheduled' && slot ? (
                            <Link
                                className="inline-flex items-center gap-2 text-xs font-medium text-primary hover:underline"
                                aria-label={'Open Schedule for ' + title}
                                href={clientScheduleHref(clientId, {
                                    date: slot.slice(0, 10),
                                    view: 'week',
                                    layout: 'list',
                                })}
                            >
                                <CalendarDays className="size-4" />
                                Scheduled · {testDateLabel(slot)} ·{' '}
                                {slot.slice(11)} WITA
                            </Link>
                        ) : (
                            <span className="text-xs text-muted-foreground">
                                Draft
                            </span>
                        )}
                    </li>
                ))}
            </ul>
        </div>
    );
}

export function ClientTestContentGenerator(props: Props) {
    const [open, setOpen] = useState(false);
    return (
        <>
            <Button
                type="button"
                variant="outline"
                size="sm"
                aria-haspopup="dialog"
                onClick={() => setOpen(true)}
            >
                <FlaskConical /> Generate Test Content
            </Button>
            {open && (
                <GeneratorDialog {...props} close={() => setOpen(false)} />
            )}
        </>
    );
}

function GeneratorDialog({
    client,
    settings,
    close,
}: Props & { close: () => void }) {
    const [batch, setBatch] = useState<TestPreview | null>(null);
    const [media, setMedia] = useState<BatchMedia>({});
    const [created, setCreated] = useState<Created[] | null>(null);
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const request = useHttp<SetupData, PreviewResponse>({
        mode: 'once',
        times: ['09:00', '15:00'],
        start: settings.today,
        end: settings.end,
        feed: '1',
        reels: '1',
        story: '1',
    });
    const { data, processing } = request;
    const count = types.reduce((amount, key) => amount + Number(data[key]), 0);
    const busy = processing || saving;
    const once = data.mode === 'once';
    const dates = batch?.items
        .map((row) => row.slot?.slice(0, 10) ?? '')
        .filter((date) => date.length === 10)
        .sort();
    const end = once ? (dates?.at(-1) ?? data.start) : data.end;
    const scheduled =
        batch?.items.filter((row) => row.slot?.length === 16).length ?? 0;
    const invalidSlots =
        once &&
        batch &&
        batch.items.some(
            (row) =>
                row.slot !== null &&
                (row.slot.length !== 16 || row.slot.slice(0, 10) < data.start),
        );
    const files = Object.fromEntries(
        types.flatMap((key) =>
            media[key] && Number(data[key]) > 0 ? [[key, media[key]]] : [],
        ),
    ) as Record<string, File>;
    const tooLarge =
        Object.values(files).reduce((bytes, file) => bytes + file.size, 0) >
        48 * 1024 * 1024;
    const error = Object.values(request.errors)[0] ?? Object.values(errors)[0];

    async function prepare() {
        setErrors({});
        try {
            const result = await request.submit(preview(client.id));
            setBatch({
                slots: result.slots,
                items: result.items.map((row) => ({ ...row, target: 'both' })),
            });
        } catch {
            setErrors({
                preview:
                    'Could not load available slots. Check the date range and try again.',
            });
        }
    }

    function save() {
        if (!batch || busy || invalidSlots) {
            return;
        }
        setErrors({});
        setSaving(true);
        router.post(
            store.url(client.id),
            {
                start: data.start,
                mode: data.mode,
                end,
                items: batch.items.map(({ format, target, slot }) => ({
                    format,
                    target,
                    slot,
                })),
                media: files,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) =>
                    setCreated(page.flash.testDrafts as Created[]),
                onError: (messages) => setErrors(messages),
                onFinish: () => setSaving(false),
            },
        );
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !busy) {
                    close();
                }
            }}
        >
            <DialogContent className="flex max-h-[92dvh] min-w-0 flex-col gap-0 overflow-clip p-0 sm:max-w-4xl">
                <DialogHeader className="shrink-0 border-b p-4 pr-12 text-left sm:p-6 sm:pr-12">
                    <DialogTitle>
                        {created
                            ? 'Test content saved'
                            : batch
                              ? 'Preview test content'
                              : 'Generate Test Content'}
                    </DialogTitle>
                    <DialogDescription className="wrap-anywhere">
                        {client.name} ·{' '}
                        {batch
                            ? testDateLabel(data.start) +
                              ' – ' +
                              testDateLabel(end) +
                              ' · WITA'
                            : 'Local testing only'}
                    </DialogDescription>
                </DialogHeader>
                <div
                    key={created ? 'saved' : batch ? 'preview' : 'setup'}
                    className="min-h-0 min-w-0 overflow-y-auto overscroll-contain p-4 sm:p-6"
                >
                    {created ? (
                        <BatchResults created={created} clientId={client.id} />
                    ) : batch ? (
                        <TestContentPreview
                            batch={batch}
                            start={once ? data.start : undefined}
                            errors={errors}
                            disabled={busy}
                            onChange={(items) => {
                                setBatch({ ...batch, items });
                                setErrors(
                                    Object.fromEntries(
                                        Object.entries(errors).filter(
                                            ([key]) => {
                                                const index = Number(
                                                    key.split('.')[1],
                                                );
                                                return (
                                                    !key.startsWith('items.') ||
                                                    items[index] ===
                                                        batch.items[index]
                                                );
                                            },
                                        ),
                                    ),
                                );
                            }}
                        />
                    ) : (
                        <BatchSetup
                            settings={settings}
                            data={data}
                            media={media}
                            count={count}
                            disabled={busy}
                            onPreview={() => void prepare()}
                            onTimes={(times) => {
                                setErrors({});
                                request.clearErrors();
                                request.setData('times', times);
                            }}
                            onChange={(field, value) => {
                                setErrors({});
                                request.clearErrors();
                                request.setData(field, value);
                            }}
                            onFile={(format, file) => {
                                setMedia({ ...media, [format]: file });
                                setErrors({});
                            }}
                        />
                    )}
                </div>
                <DialogFooter className="shrink-0 flex-row flex-wrap items-center justify-end border-t p-4">
                    {created ? (
                        <Button onClick={close}>Done</Button>
                    ) : (
                        <>
                            {error || tooLarge ? (
                                <InputError
                                    role="alert"
                                    className="w-full"
                                    message={
                                        tooLarge
                                            ? 'The total upload must be 48 MB or smaller.'
                                            : error
                                    }
                                />
                            ) : (
                                <p className="mr-auto w-full text-xs text-muted-foreground sm:w-auto sm:flex-1">
                                    {!batch
                                        ? 'Review dates and platforms before scheduling.'
                                        : scheduled
                                          ? 'Scheduled items will publish automatically to the selected Meta accounts.'
                                          : 'No items will be queued.'}
                                </p>
                            )}
                            <Button
                                type="button"
                                variant="outline"
                                disabled={busy}
                                onClick={() => {
                                    if (!batch) {
                                        close();
                                        return;
                                    }
                                    setBatch(null);
                                    setErrors({});
                                }}
                            >
                                {batch ? 'Back' : 'Cancel'}
                            </Button>
                            {batch ? (
                                <Button
                                    type="button"
                                    onClick={save}
                                    disabled={busy || !!invalidSlots}
                                >
                                    {saving
                                        ? 'Saving…'
                                        : scheduled
                                          ? 'Schedule ' +
                                            scheduled +
                                            (count > scheduled
                                                ? ' & save ' +
                                                  (count - scheduled) +
                                                  (count - scheduled === 1
                                                      ? ' draft'
                                                      : ' drafts')
                                                : '')
                                          : 'Save ' +
                                            count +
                                            (count === 1
                                                ? ' draft'
                                                : ' drafts')}
                                </Button>
                            ) : (
                                <Button
                                    type="submit"
                                    form="test-content-setup"
                                    disabled={
                                        busy ||
                                        tooLarge ||
                                        (once &&
                                            new Set(data.times).size !==
                                                data.times.length) ||
                                        count < 1 ||
                                        count > settings.maxItems
                                    }
                                >
                                    {processing ? 'Loading…' : 'Preview batch'}
                                </Button>
                            )}
                        </>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
