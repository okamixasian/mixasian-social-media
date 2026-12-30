import { useBulkDraft } from '@/hooks/use-bulk-draft';
import { remainingErrors } from '@/lib/bulk-schedule-errors';
import { BulkDraftCard, DeleteBulkDraft } from '@/components/bulk-draft-card';
import { useLeaveConfirmation, useWitaMinute } from '@/hooks/use-bulk-schedule';
import { Link } from '@inertiajs/react';
import { ArrowLeft, CalendarPlus, Plus, Save, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    BulkScheduleItem,
    BulkItemEditor,
} from '@/components/bulk-schedule-item';
import { BulkScheduleDefaults } from '@/components/bulk-schedule-defaults';
import type { DraftForm } from '@/hooks/use-content-editor';
import { clientScheduleHref } from '@/components/client-schedule-navigation';
import InputError from '@/components/input-error';
import { useBulkScheduleSubmit } from '@/hooks/use-bulk-schedule-submit';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { WorkspacePage } from '@/components/workspace-page';
import {
    applyRowChanges,
    assignSlots,
    availableSlots,
    issues,
    primaryIssue,
    mb,
    newRow,
    reviewContentCount,
    uploadProblem,
} from '@/lib/bulk-schedule';
import type {
    BulkDraft,
    BulkDraftSummary,
    BatchDateRange,
    UploadFormat,
    BatchRow,
    BatchErrors,
    Defaults,
    Limits,
} from '@/lib/bulk-schedule';
import type {
    ClientScheduleContext,
    ClientSummary,
    MetaSummary,
    MetaProfilePictures,
} from '@/types/client-content';

import { show } from '@/routes/clients';
import { formats } from '@/types/client-content';

type Props = {
    client: ClientSummary;
    connection: MetaSummary | null;
    directMediaUpload: boolean;
    destination: string | null;
    publishAccountPictures?: MetaProfilePictures | null;
    now: string;
    limits: Limits;
    draftLimits: Limits;
    bulkDraft: BulkDraft | null;
    existingDraft: BulkDraftSummary | null;
    context: ClientScheduleContext | null;
};

export default function BulkSchedule({
    client,
    connection,
    directMediaUpload,
    destination,
    publishAccountPictures,
    now: serverTime,
    limits: normalLimits,
    draftLimits,
    bulkDraft,
    existingDraft,
    context,
}: Props) {
    const now = useWitaMinute(serverTime);
    const today = now.slice(0, 10);
    const {
        defaults,
        setDefaults,
        rows,
        setRows,
        uploadFormat,
        setUploadFormat,
        errors,
        setErrors,
        message,
        setMessage,
        nextId,
        payload,
        metadata,
        snapshot,
        onSaved,
        hasMediaErrors,
        dirty,
        loading,
    } = useBulkDraft(bulkDraft, today);
    const limits = snapshot.version ? draftLimits : normalLimits;
    const [editorDirty, setEditorDirty] = useState(false);
    const [selected, setSelected] = useState<BatchRow | null>(null);
    const fileInput = useRef<HTMLInputElement>(null);
    const publishTime = defaults.time;
    const slots = availableSlots(defaults.range, publishTime, now);
    const problems = rows.map((row) => issues(row, now, !!publishTime));
    const ready = problems.filter(
        (list, i) => !list.length && !errors[rows[i].id],
    ).length;
    const uploadError = uploadProblem(payload, limits, snapshot.keys);
    const draftError = uploadProblem(payload, draftLimits, snapshot.keys);
    const unavailable = !client.is_active
        ? 'Aktifkan klien sebelum menjadwalkan konten.'
        : !connection || connection.needs_reconnect
          ? 'Hubungkan akun Meta aktif sebelum menjadwalkan publikasi.'
          : '';
    const batchReady =
        rows.length > 0 &&
        ready === rows.length &&
        !uploadError &&
        !unavailable;
    const { submit, submitUrl, draftUrl, saving, canSubmit, busy, progress } =
        useBulkScheduleSubmit({
            clientId: client.id,
            directMediaUpload,
            context: context ?? undefined,
            destination,
            rows,
            batchReady,
            snapshot,
            onSaved,
            onMessage: setMessage,
            onValidationError: showValidationErrors,
        });
    const guard = useLeaveConfirmation(
        dirty || editorDirty,
        busy,
        submitUrl,
        draftUrl,
    );
    const firstIssue = rows.find(
        (row, index) => problems[index].length || errors[row.id],
    );
    function change(updated: BatchRow[]) {
        setRows(updated);
        setErrors(remainingErrors(errors, rows, updated));
        setMessage('');
    }
    function changeSchedule(range: BatchDateRange, time: string) {
        setDefaults({ ...defaults, range, time });
        change(assignSlots(rows, availableSlots(range, time, now)));
    }
    function changePlatforms(platforms: Defaults['platforms']) {
        setDefaults({ ...defaults, platforms });
        change(
            rows.map((row) =>
                row.manualPlatforms
                    ? row
                    : { ...row, content: { ...row.content, platforms } },
            ),
        );
    }
    function append(files: File[]) {
        if (!files.length) return;
        if (rows.length + files.length > limits.items) {
            setMessage(
                'Batas konten per pengiriman adalah ' +
                    limits.items +
                    ' konten.',
            );
            return;
        }
        if (files.length + payload.uploads.length > limits.files) {
            setMessage(
                'Maksimal ' + limits.files + ' file dalam satu pengiriman.',
            );
            return;
        }
        const added = files.map((file) => {
            const row = newRow(nextId.current++, defaults.platforms, file);
            if (uploadFormat !== 'auto') row.content.format = uploadFormat;
            return row;
        });
        change([...rows, ...assignSlots(added, slots, rows)]);
    }
    function add() {
        const row = newRow(nextId.current++, defaults.platforms);
        setSelected(assignSlots([row], slots, rows)[0]);
    }
    function apply(row: BatchRow, content: DraftForm) {
        change(applyRowChanges(rows, row, content));
        setSelected(null);
    }
    function duplicate(row: BatchRow) {
        if (rows.length >= limits.items) {
            setMessage('Jumlah konten sudah mencapai batas.');
            return;
        }
        const copy = { ...row, id: nextId.current++, manualSlot: false };
        change([...rows, ...assignSlots([copy], slots, rows)]);
    }
    function showValidationErrors(byId: BatchErrors, message: string) {
        setErrors(byId);
        setMessage(message);
        const first = rows.find((row) => byId[row.id]);
        if (first)
            requestAnimationFrame(() =>
                document
                    .getElementById('bulk-row-' + first.id)
                    ?.scrollIntoView({ block: 'center' }),
            );
    }
    const totalBytes = payload.uploads.reduce(
        (sum, file) => sum + file.size,
        0,
    );
    const draftVersion = snapshot.version ?? bulkDraft?.version;
    const deleteAction = draftVersion && client.is_active && (
        <DeleteBulkDraft
            clientId={client.id}
            version={draftVersion}
            disabled={busy || loading === 'loading'}
            onDeleted={() => {
                location.href = show.url(client.id, {
                    query: { tab: 'content', content_view: 'bulk' },
                });
            }}
        />
    );
    if (loading)
        return (
            <WorkspacePage
                title="Jadwal massal"
                subtitle={client.name}
                action={deleteAction}
            >
                {loading === 'loading' ? (
                    <p role="status">Memuat media draf…</p>
                ) : (
                    <div role="alert">
                        Gagal memuat draf.{' '}
                        <Button onClick={() => location.reload()}>
                            Coba lagi
                        </Button>
                    </div>
                )}
            </WorkspacePage>
        );
    return (
        <WorkspacePage
            title="Jadwal massal"
            subtitle={client.name}
            action={
                <div className="flex flex-wrap items-center gap-2">
                    <Button asChild variant="outline">
                        <Link
                            href={
                                context
                                    ? clientScheduleHref(client.id, context)
                                    : show(client.id, {
                                          query: { tab: 'content' },
                                      })
                            }
                        >
                            <ArrowLeft /> Kembali ke{' '}
                            {context ? 'Jadwal' : 'Konten'}
                        </Link>
                    </Button>
                    {deleteAction}
                </div>
            }
        >
            <div className="grid min-w-0 gap-4">
                {existingDraft && (
                    <BulkDraftCard clientId={client.id} draft={existingDraft} />
                )}
                <BulkScheduleDefaults
                    range={defaults.range}
                    today={today}
                    publishTime={publishTime}
                    platforms={defaults.platforms}
                    connection={connection}
                    accountPictures={publishAccountPictures}
                    busy={busy}
                    unavailable={unavailable}
                    onRangeChange={(range) =>
                        changeSchedule(range, publishTime)
                    }
                    onTimeChange={(time) =>
                        changeSchedule(defaults.range, time)
                    }
                    onPlatformsChange={changePlatforms}
                />
                <section className="@container min-w-0 rounded-lg border bg-card">
                    <header className="grid min-w-0 items-center gap-3 border-b p-4 sm:p-5 @min-[49rem]:grid-cols-[minmax(0,1fr)_auto]">
                        <h2 className="font-semibold">
                            Tinjau konten ·{' '}
                            {reviewContentCount(rows, defaults.range)}
                        </h2>
                        <div className="grid min-w-0 grid-cols-2 items-center gap-2 @min-[35rem]:flex">
                            <div className="col-span-2 flex items-center justify-between gap-2 @min-[35rem]:mr-auto @min-[49rem]:mr-1">
                                <Label htmlFor="upload-format">
                                    Jenis konten
                                </Label>
                                <Select
                                    disabled={busy}
                                    value={uploadFormat}
                                    onValueChange={(value) =>
                                        setUploadFormat(value as UploadFormat)
                                    }
                                >
                                    <SelectTrigger
                                        id="upload-format"
                                        className="w-24 max-sm:data-[size=default]:h-11"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="auto">
                                            Auto
                                        </SelectItem>
                                        <SelectItem value="feed">
                                            {formats.feed.label}
                                        </SelectItem>
                                        <SelectItem value="story">
                                            {formats.story.label}
                                        </SelectItem>
                                        <SelectItem value="reels">
                                            {formats.reels.label}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <Input
                                className="hidden"
                                type="file"
                                aria-label="Unggah file"
                                ref={fileInput}
                                multiple
                                disabled={busy}
                                accept={
                                    uploadFormat === 'auto'
                                        ? formats.story.accept
                                        : formats[uploadFormat].accept
                                }
                                onChange={(event) => {
                                    append(
                                        Array.from(event.target.files ?? []),
                                    );
                                    event.target.value = '';
                                }}
                            />
                            <Button
                                className="max-[359px]:text-xs max-sm:h-11 max-sm:gap-1 max-sm:px-2"
                                variant="outline"
                                disabled={busy || rows.length >= limits.items}
                                onClick={() => fileInput.current?.click()}
                            >
                                <Upload />
                                Unggah file
                            </Button>
                            <Button
                                className="max-[359px]:text-xs max-sm:h-11 max-sm:gap-1 max-sm:px-2"
                                disabled={busy || rows.length >= limits.items}
                                onClick={add}
                            >
                                <Plus />
                                Tambah konten
                            </Button>
                        </div>
                    </header>
                    {rows.length === 0 ? (
                        <div className="grid justify-items-center gap-2 px-4 py-10 text-center">
                            <CalendarPlus className="size-7 text-muted-foreground" />
                            <p className="text-sm font-medium">
                                Unggah file atau tambahkan konten untuk memulai.
                            </p>
                        </div>
                    ) : (
                        <ol className="grid min-w-0">
                            {rows.map((row, index) => (
                                <BulkScheduleItem
                                    key={row.id}
                                    number={index + 1}
                                    row={row}
                                    connection={connection}
                                    disabled={busy}
                                    issue={primaryIssue(
                                        problems[index],
                                        errors[row.id],
                                    )}
                                    onSlot={(slot) =>
                                        change(
                                            applyRowChanges(
                                                rows,
                                                { ...row, manualSlot: true },
                                                { ...row.content, slot },
                                            ),
                                        )
                                    }
                                    onEdit={() => setSelected(row)}
                                    onDuplicate={() => duplicate(row)}
                                    onRemove={() =>
                                        change(
                                            rows.filter(
                                                (item) => item.id !== row.id,
                                            ),
                                        )
                                    }
                                />
                            ))}
                        </ol>
                    )}
                </section>
                <footer className="sticky bottom-2 z-10 grid min-w-0 gap-2 rounded-lg border bg-card p-4 shadow-md sm:px-5 [@media(max-height:480px)]:static">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div aria-live="polite" className="grid gap-1">
                            <p className="text-sm font-semibold">
                                {ready} dari {rows.length} siap ·{' '}
                                {(totalBytes / mb).toFixed(1)} MB
                                {firstIssue && (
                                    <button
                                        type="button"
                                        className="ml-2 cursor-pointer text-xs font-medium underline underline-offset-2 hover:text-primary"
                                        onClick={() =>
                                            document
                                                .getElementById(
                                                    'bulk-row-' + firstIssue.id,
                                                )
                                                ?.scrollIntoView({
                                                    block: 'center',
                                                })
                                        }
                                    >
                                        Periksa masalah
                                    </button>
                                )}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                48 MB per konten · Maksimal {limits.items}{' '}
                                konten dan {limits.files} file
                                {limits.bodyBytes
                                    ? ' · Batas unggahan ' +
                                      (limits.bodyBytes / mb).toFixed(1) +
                                      ' MB'
                                    : ''}
                            </p>
                        </div>
                        <div className="flex w-full flex-wrap gap-2 sm:w-auto">
                            <Button
                                variant="outline"
                                disabled={
                                    busy ||
                                    !!existingDraft ||
                                    hasMediaErrors ||
                                    !dirty ||
                                    !!selected
                                }
                                onClick={() =>
                                    draftError
                                        ? setMessage(draftError)
                                        : void submit(metadata)
                                }
                            >
                                <Save />
                                {saving
                                    ? 'Menyimpan ' + progress + '%'
                                    : 'Simpan draf'}
                            </Button>
                            <Button
                                className="h-11 flex-1 sm:h-9"
                                onClick={() => void submit()}
                                disabled={!canSubmit}
                            >
                                <CalendarPlus />
                                {busy && !saving
                                    ? 'Menjadwalkan ' + progress + '%'
                                    : 'Jadwalkan ' + rows.length + ' konten'}
                            </Button>
                        </div>
                    </div>
                    <InputError role="alert" message={uploadError || message} />
                </footer>
            </div>
            {selected && (
                <BulkItemEditor
                    key={selected.id}
                    row={selected}
                    isNew={!rows.some((row) => row.id === selected.id)}
                    client={client}
                    connection={connection}
                    pictures={publishAccountPictures}
                    errors={errors[selected.id]}
                    onClose={() => setSelected(null)}
                    onDirtyChange={setEditorDirty}
                    onSave={(data) => apply(selected, data)}
                />
            )}
            {guard}
        </WorkspacePage>
    );
}
BulkSchedule.layout = { showDesktopHeader: false };
