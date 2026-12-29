import type { BatchRow, BatchErrors } from '@/lib/bulk-schedule';
import type { DraftForm } from '@/hooks/use-content-editor';
export function mapBatchErrors(
    submitted: readonly BatchRow[],
    messages: Record<string, string>,
    saving = false,
) {
    const byId: BatchErrors = {};
    const global = new Set<string>();
    for (const [key, error] of Object.entries(messages)) {
        const [group, index, ...fields] = key.split('.');
        const row = group === 'items' ? submitted[Number(index)] : undefined;
        if (!row) {
            global.add(error);
            continue;
        }
        (byId[row.id] ??= {})[fields.join('.')] = error;
        if (fields[0] === 'publication') global.add(error);
    }

    return {
        byId,
        message:
            [...global].join(' ') ||
            (saving
                ? 'Draf gagal disimpan. Periksa baris yang ditandai.'
                : 'Tidak ada konten yang dijadwalkan. Periksa baris yang ditandai.'),
    };
}

// A changed slot cannot fix a bad file, or vice versa.
export function remainingErrors(
    errors: BatchErrors,
    previous: BatchRow[],
    next: BatchRow[],
): BatchErrors {
    const result: BatchErrors = {};
    for (const row of next) {
        if (!errors[row.id]) continue;
        const before = previous.find((item) => item.id === row.id)?.content;
        if (!before) continue;
        const after = row.content;
        for (const [key, message] of Object.entries(errors[row.id])) {
            const field =
                key === 'rendered_music_video'
                    ? 'music'
                    : (key.split('.')[0] as keyof DraftForm);
            if (
                field === 'music' &&
                (before.music !== after.music ||
                    before.media[0] !== after.media[0])
            )
                continue;
            if (field !== 'slot' && before.format !== after.format) continue;
            if (
                field === 'media' &&
                (before.music !== after.music || before.cover !== after.cover)
            )
                continue;
            const oldValue = before[field],
                newValue = after[field];
            const unchanged =
                Array.isArray(oldValue) && Array.isArray(newValue)
                    ? oldValue.length === newValue.length &&
                      oldValue.every(
                          (value, index) => value === newValue[index],
                      )
                    : oldValue !== undefined && oldValue === newValue;
            if (unchanged) (result[row.id] ??= {})[key] = message;
        }
    }
    return result;
}
