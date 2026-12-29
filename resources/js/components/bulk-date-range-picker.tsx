import { CalendarDays } from 'lucide-react';
import { useState } from 'react';
import { CompactMonthCalendar } from '@/components/compact-month-calendar';
import InputError from '@/components/input-error';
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
import { Label } from '@/components/ui/label';
import { batchPeriodDays, batchRangeError } from '@/lib/bulk-schedule';
import type { BatchDateRange } from '@/lib/bulk-schedule';
import { calendarDate } from '@/lib/calendar';

const dateLabel = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});
const monthLabel = new Intl.DateTimeFormat('id-ID', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});

function calendarMonth(date: string, today: string) {
    const first = calendarDate(date.slice(0, 7) + '-01');
    function boundary(offset: number, day = 1) {
        const cursor = new Date(first);
        cursor.setUTCMonth(first.getUTCMonth() + offset, day);
        return cursor.toISOString().slice(0, 10);
    }
    return {
        date,
        today,
        label: monthLabel.format(first),
        start: boundary(0),
        end: boundary(1, 0),
        previous: boundary(-1),
        next: boundary(1),
    };
}

export function BulkDateRangePicker({
    value,
    today,
    disabled,
    onChange,
}: {
    value: BatchDateRange;
    today: string;
    disabled: boolean;
    onChange: (value: BatchDateRange) => void;
}) {
    const [open, setOpen] = useState(false);
    const [draft, setDraft] = useState(value);
    const [field, setField] = useState<'start' | 'end'>('start');
    const [month, setMonth] = useState(value.start);
    const error = draft.end ? batchRangeError(draft) : undefined;

    function selectDate(date: string) {
        setMonth(date);
        if (field === 'start') {
            setDraft({ start: date, end: '' });
            setField('end');
        } else {
            setDraft({ ...draft, end: date });
        }
    }

    return (
        <div className="grid min-w-0 gap-2">
            <Label htmlFor="batch-range">Rentang tanggal</Label>
            <Dialog
                open={open}
                onOpenChange={(next) => {
                    if (next) {
                        setDraft(value);
                        setMonth(value.start);
                        setField('start');
                    }
                    setOpen(next);
                }}
            >
                <DialogTrigger asChild>
                    <Button
                        id="batch-range"
                        type="button"
                        variant="outline"
                        disabled={disabled}
                        className="h-auto min-h-9 w-full min-w-0 justify-start text-left whitespace-normal max-sm:min-h-11"
                    >
                        <CalendarDays />
                        {dateLabel.formatRange(
                            calendarDate(value.start),
                            calendarDate(value.end),
                        )}
                    </Button>
                </DialogTrigger>
                <DialogContent className="max-h-[92dvh] gap-3 overflow-y-auto p-4 sm:max-w-md sm:p-5">
                    <DialogHeader className="pr-6 text-left">
                        <DialogTitle>Rentang tanggal</DialogTitle>
                        <DialogDescription>
                            Pilih tanggal awal dan akhir dalam WITA. Keduanya
                            termasuk dalam batas {batchPeriodDays} hari.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid grid-cols-2 gap-2" aria-live="polite">
                        {(['start', 'end'] as const).map((key) => (
                            <Button
                                key={key}
                                type="button"
                                variant="outline"
                                className="grid h-auto min-w-0 justify-start gap-1 text-left whitespace-normal aria-pressed:border-primary aria-pressed:bg-primary/5"
                                aria-pressed={field === key}
                                aria-invalid={key === 'end' && !!error}
                                aria-describedby={
                                    key === 'end' && error
                                        ? 'range-error'
                                        : undefined
                                }
                                onClick={() => {
                                    setField(key);
                                    setMonth(draft[key] || draft.start);
                                }}
                            >
                                <span className="text-xs text-muted-foreground">
                                    {key === 'start'
                                        ? 'Tanggal awal'
                                        : 'Tanggal akhir'}
                                </span>
                                {draft[key]
                                    ? dateLabel.format(calendarDate(draft[key]))
                                    : 'Pilih tanggal'}
                            </Button>
                        ))}
                    </div>
                    <InputError id="range-error" role="alert" message={error} />
                    <CompactMonthCalendar
                        month={calendarMonth(month, today)}
                        counts={{}}
                        range={draft}
                        onMonthChange={setMonth}
                        onDateChange={selectDate}
                    />
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                Batal
                            </Button>
                        </DialogClose>
                        <Button
                            type="button"
                            disabled={disabled || !draft.end || !!error}
                            onClick={() => {
                                onChange(draft);
                                setOpen(false);
                            }}
                        >
                            Terapkan rentang
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
