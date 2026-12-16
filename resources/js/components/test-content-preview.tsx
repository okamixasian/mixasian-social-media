import { CalendarPlus, Eraser } from 'lucide-react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { calendarDate, fullDate } from '@/lib/calendar';
import { formats, platforms } from '@/types/client-content';
import type { ContentFormat } from '@/types/client-content';

export type TestRow = {
    title: string;
    format: ContentFormat;
    target: string;
    slot: string | null;
};

export type TestPreview = {
    slots: string[];
    items: TestRow[];
};

const dateFormat = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});

export function testDateLabel(slot: string) {
    return dateFormat.format(calendarDate(slot.slice(0, 10)));
}

export function TestContentPreview({
    batch,
    start,
    errors,
    onChange,
    disabled,
}: {
    batch: TestPreview;
    start?: string;
    errors: Record<string, string>;
    onChange: (rows: TestRow[]) => void;
    disabled: boolean;
}) {
    const { slots, items } = batch;
    const occupied = new Set(items.map((row) => row.slot));
    const free = slots.filter((slot) => !occupied.has(slot));
    const unassigned = items.filter((row) => !row.slot).length;
    const scheduled = items.filter((row) => row.slot?.length === 16).length;
    const byDate = new Map<string, string[]>();
    for (const slot of slots) {
        const date = slot.slice(0, 10);
        if (!byDate.has(date)) byDate.set(date, []);
        byDate.get(date)?.push(slot);
    }

    function update(index: number, changes: Partial<TestRow>) {
        onChange(
            items.map((row, i) => (i === index ? { ...row, ...changes } : row)),
        );
    }

    function fillRemaining() {
        const available = free.values();
        onChange(
            items.map((row) =>
                row.slot
                    ? row
                    : { ...row, slot: available.next().value ?? null },
            ),
        );
    }

    return (
        <div className="grid min-w-0 gap-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p aria-live="polite" className="text-sm font-medium">
                    {scheduled} scheduled · {unassigned}{' '}
                    {unassigned === 1 ? 'draft' : 'drafts'}
                    {scheduled + unassigned < items.length &&
                        ' · ' +
                            (items.length - scheduled - unassigned) +
                            ' incomplete'}
                </p>
                <div className="flex flex-wrap gap-1">
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        disabled={disabled || unassigned === items.length}
                        onClick={() =>
                            onChange(
                                items.map((row) => ({
                                    ...row,
                                    slot: null,
                                })),
                            )
                        }
                    >
                        <Eraser /> Clear slots
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={disabled || !unassigned || !free.length}
                        onClick={fillRemaining}
                    >
                        <CalendarPlus /> Auto-fill
                    </Button>
                </div>
            </div>
            {!start && unassigned > 0 && (
                <p className="rounded-md bg-amber-500/10 p-3 text-xs leading-relaxed text-amber-800 dark:text-amber-200">
                    {!slots.length &&
                        'No free slots in this range. Change the dates or check Weekly schedule in Detail Account. '}
                    {unassigned}{' '}
                    {unassigned === 1 ? 'draft will' : 'drafts will'} be saved
                    without scheduling.
                </p>
            )}
            <ol className="divide-y rounded-lg border bg-card">
                {items.map((row, index) => {
                    const date = row.slot?.split(' ')[0];
                    const allowed = (slot: string) =>
                        slot === row.slot || !occupied.has(slot);
                    const times = date ? byDate.get(date)?.filter(allowed) : [];
                    const label = row.title;
                    return (
                        <li key={label} className="grid min-w-0 gap-2 p-3">
                            <div className="grid min-w-0 items-center gap-2 min-[860px]:grid-cols-[1fr_1.25fr_1fr_0.8fr]">
                                <div className="grid gap-1">
                                    <strong className="text-sm font-semibold">
                                        {label}
                                    </strong>
                                    <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                        {formats[row.format].label}
                                        {start && date?.length === 10 && (
                                            <span className="basis-full">
                                                {fullDate.format(
                                                    calendarDate(date),
                                                )}
                                            </span>
                                        )}
                                        {start && row.slot !== null && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                className="h-7 px-2"
                                                disabled={disabled}
                                                aria-label={
                                                    'Clear slot for ' + label
                                                }
                                                onClick={() =>
                                                    update(index, {
                                                        slot: null,
                                                    })
                                                }
                                            >
                                                Clear slot
                                            </Button>
                                        )}
                                        {!row.slot && (
                                            <Badge
                                                variant="outline"
                                                className="text-amber-800 dark:text-amber-200"
                                            >
                                                Draft
                                            </Badge>
                                        )}
                                    </div>
                                </div>
                                <Select
                                    value={row.target}
                                    disabled={disabled}
                                    onValueChange={(target) =>
                                        update(index, { target })
                                    }
                                >
                                    <SelectTrigger
                                        className="w-full min-w-0 text-xs"
                                        aria-label={'Platforms for ' + label}
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent avoidCollisions>
                                        <SelectItem value="both">
                                            Instagram + Facebook
                                        </SelectItem>
                                        {platforms.map((platform) => (
                                            <SelectItem
                                                key={platform.key}
                                                value={platform.key}
                                            >
                                                {platform.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <div className="grid min-w-0 grid-cols-1 gap-2 min-[375px]:grid-cols-[minmax(0,1fr)_6rem] min-[860px]:contents">
                                    {start ? (
                                        <>
                                            <Input
                                                type="date"
                                                aria-label={'Date for ' + label}
                                                value={date ?? ''}
                                                min={start}
                                                disabled={disabled}
                                                onChange={(e) =>
                                                    update(index, {
                                                        slot:
                                                            e.target.value +
                                                            ' ' +
                                                            (row.slot?.split(
                                                                ' ',
                                                            )[1] ?? ''),
                                                    })
                                                }
                                            />
                                            <Input
                                                type="time"
                                                aria-label={
                                                    'Time in WITA for ' + label
                                                }
                                                value={
                                                    row.slot?.split(' ')[1] ??
                                                    ''
                                                }
                                                disabled={disabled}
                                                onChange={(e) =>
                                                    update(index, {
                                                        slot:
                                                            (row.slot?.split(
                                                                ' ',
                                                            )[0] ?? '') +
                                                            ' ' +
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </>
                                    ) : (
                                        <>
                                            <Select
                                                value={date ?? 'none'}
                                                disabled={
                                                    disabled || !slots.length
                                                }
                                                onValueChange={(next) =>
                                                    update(index, {
                                                        slot:
                                                            byDate
                                                                .get(next)
                                                                ?.find(
                                                                    allowed,
                                                                ) ?? null,
                                                    })
                                                }
                                            >
                                                <SelectTrigger
                                                    className="w-full min-w-0 text-xs"
                                                    aria-label={
                                                        'Date for ' + label
                                                    }
                                                >
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent
                                                    avoidCollisions
                                                    className="max-h-64"
                                                >
                                                    <SelectItem value="none">
                                                        No slot
                                                    </SelectItem>
                                                    {Array.from(
                                                        byDate,
                                                        ([key, values]) => (
                                                            <SelectItem
                                                                key={key}
                                                                value={key}
                                                                disabled={
                                                                    !values.some(
                                                                        allowed,
                                                                    )
                                                                }
                                                            >
                                                                {testDateLabel(
                                                                    key,
                                                                )}
                                                            </SelectItem>
                                                        ),
                                                    )}
                                                </SelectContent>
                                            </Select>
                                            <Select
                                                value={row.slot ?? ''}
                                                disabled={disabled || !date}
                                                onValueChange={(slot) =>
                                                    update(index, { slot })
                                                }
                                            >
                                                <SelectTrigger
                                                    className="w-full min-w-0 text-xs tabular-nums"
                                                    aria-label={
                                                        'Time in WITA for ' +
                                                        label
                                                    }
                                                >
                                                    <SelectValue placeholder="Time" />
                                                </SelectTrigger>
                                                <SelectContent
                                                    avoidCollisions
                                                    className="max-h-64"
                                                >
                                                    {times?.map((slot) => (
                                                        <SelectItem
                                                            key={slot}
                                                            value={slot}
                                                        >
                                                            {slot.slice(11)}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </>
                                    )}
                                </div>
                            </div>
                            <InputError
                                message={
                                    start &&
                                    row.slot !== null &&
                                    (row.slot.length !== 16 ||
                                        row.slot.slice(0, 10) < start)
                                        ? 'Choose a date on or after the start date and a WITA time, or clear the slot.'
                                        : (errors['items.' + index + '.slot'] ??
                                          errors[
                                              'items.' + index + '.publication'
                                          ] ??
                                          errors[
                                              'items.' + index + '.target'
                                          ] ??
                                          errors['items.' + index + '.format'])
                                }
                            />
                            <InputError
                                message={
                                    errors['media.' + row.format] &&
                                    errors['media.' + row.format] +
                                        ' Go back to change the file.'
                                }
                            />
                        </li>
                    );
                })}
            </ol>
        </div>
    );
}
