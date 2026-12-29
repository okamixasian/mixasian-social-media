import { CalendarDays } from 'lucide-react';
import { useId, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatWitaSlot, witaDate } from '@/lib/client-content-time';

const hours = Array.from({ length: 24 }, (_, i) => String(i).padStart(2, '0'));
const minutes = Array.from({ length: 60 }, (_, i) =>
    String(i).padStart(2, '0'),
);

type Props = {
    value: string | null;
    disabled: boolean;
    error?: string;
    onChange: (slot: string | null) => void;
};

export function ClientScheduleTimePicker({
    value,
    disabled,
    error,
    onChange,
}: Props) {
    const id = useId();
    const [date, setDate] = useState(() => value?.slice(0, 10) ?? witaDate());
    const [time, setTime] = useState(() => value?.slice(11, 16) ?? '');
    const selectedHour = time ? time.slice(0, 2) : '';
    const selectedMinute = time ? time.slice(3, 5) : '';

    function update(day: string, hour: string) {
        const normalizedTime = hour.slice(0, 5);
        setDate(day);
        setTime(normalizedTime);
        onChange(day && normalizedTime ? day + ' ' + normalizedTime : null);
    }

    function updatePart(part: 'hour' | 'minute', next: string) {
        const hh = part === 'hour' ? next : selectedHour || '00';
        const mm = part === 'minute' ? next : selectedMinute || '00';
        update(date, hh + ':' + mm);
    }

    return (
        <fieldset
            disabled={disabled}
            className="grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2"
            aria-describedby={error ? id : undefined}
        >
            <div className="grid min-w-0 gap-2">
                <Label htmlFor={id + '-date'}>Tanggal tayang (WITA)</Label>
                <Input
                    id={id + '-date'}
                    type="date"
                    required={!!time}
                    min={witaDate()}
                    value={date}
                    onChange={(event) => update(event.target.value, time)}
                />
            </div>
            <div className="grid min-w-0 gap-2">
                <Label htmlFor={id + '-hour'}>Jam tayang (WITA)</Label>
                <div className="flex min-w-0 items-center gap-1.5">
                    <Select
                        disabled={disabled}
                        value={selectedHour}
                        onValueChange={(next) => updatePart('hour', next)}
                    >
                        <SelectTrigger
                            id={id + '-hour'}
                            aria-label="Jam"
                            className="w-full min-w-0 tabular-nums"
                        >
                            <SelectValue placeholder="JJ" />
                        </SelectTrigger>
                        <SelectContent className="max-h-60">
                            {hours.map((hh) => (
                                <SelectItem
                                    key={hh}
                                    value={hh}
                                    className="tabular-nums"
                                >
                                    {hh}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <span
                        aria-hidden="true"
                        className="text-sm font-medium text-muted-foreground"
                    >
                        :
                    </span>
                    <Select
                        disabled={disabled}
                        value={selectedMinute}
                        onValueChange={(next) => updatePart('minute', next)}
                    >
                        <SelectTrigger
                            id={id + '-minute'}
                            aria-label="Menit"
                            className="w-full min-w-0 tabular-nums"
                        >
                            <SelectValue placeholder="MM" />
                        </SelectTrigger>
                        <SelectContent className="max-h-60">
                            {minutes.map((mm) => (
                                <SelectItem
                                    key={mm}
                                    value={mm}
                                    className="tabular-nums"
                                >
                                    {mm}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            </div>
            {error && (
                <div id={id} className="col-span-full">
                    <InputError message={error} />
                </div>
            )}
        </fieldset>
    );
}

export function BatchTimePicker({
    value,
    disabled,
    onChange,
    label,
    errorId,
}: Props & { label: string; errorId?: string }) {
    const [open, setOpen] = useState(false);
    const [slot, setSlot] = useState(value);
    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (next) setSlot(value);
                setOpen(next);
            }}
        >
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    disabled={disabled}
                    aria-describedby={errorId}
                    className="h-auto min-h-10 w-full min-w-0 py-2 whitespace-normal"
                >
                    <CalendarDays aria-hidden="true" />
                    {value ? formatWitaSlot(value) : 'Pilih jam'}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Waktu tayang</DialogTitle>
                    <DialogDescription className="wrap-anywhere">
                        {label}
                    </DialogDescription>
                </DialogHeader>
                <ClientScheduleTimePicker
                    value={value}
                    disabled={disabled}
                    onChange={setSlot}
                />
                <DialogFooter>
                    <Button
                        variant="outline"
                        type="button"
                        onClick={() => setOpen(false)}
                    >
                        Batal
                    </Button>
                    <Button
                        type="button"
                        disabled={disabled || !slot}
                        onClick={() => {
                            onChange(slot);
                            setOpen(false);
                        }}
                    >
                        Terapkan perubahan
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
