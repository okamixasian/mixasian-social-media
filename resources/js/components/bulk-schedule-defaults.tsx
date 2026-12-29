import { BulkDateRangePicker } from '@/components/bulk-date-range-picker';
import { PublishingAccounts } from '@/components/publishing-accounts';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import type { BatchDateRange, Defaults } from '@/lib/bulk-schedule';
import type { MetaProfilePictures, MetaSummary } from '@/types/client-content';

type Props = {
    range: BatchDateRange;
    today: string;
    publishTime: string;
    platforms: Defaults['platforms'];
    connection: MetaSummary | null;
    accountPictures?: MetaProfilePictures | null;
    busy: boolean;
    unavailable: string;
    onRangeChange: (range: BatchDateRange) => void;
    onTimeChange: (time: string) => void;
    onPlatformsChange: (platforms: Defaults['platforms']) => void;
};

export function BulkScheduleDefaults({
    range,
    today,
    publishTime,
    platforms,
    connection,
    accountPictures,
    busy,
    unavailable,
    onRangeChange,
    onTimeChange,
    onPlatformsChange,
}: Props) {
    return (
        <section className="grid min-w-0 gap-4 rounded-lg border bg-card p-4 sm:p-5 [&_fieldset]:min-w-0">
            <h2 className="font-semibold">Pengaturan jadwal</h2>
            <PublishingAccounts
                connection={connection}
                accountPictures={accountPictures}
                processing={busy}
                value={platforms}
                onChange={onPlatformsChange}
            />
            <div className="grid min-w-0 items-start gap-4 sm:grid-cols-2 lg:gap-2">
                <BulkDateRangePicker
                    value={range}
                    today={today}
                    disabled={busy}
                    onChange={onRangeChange}
                />
                <div className="grid min-w-0 gap-2">
                    <Label htmlFor="publish-time">Jam tayang (WITA)</Label>
                    <Input
                        id="publish-time"
                        type="time"
                        className="max-sm:h-11"
                        disabled={busy}
                        value={publishTime}
                        onChange={(event) =>
                            onTimeChange(event.currentTarget.value)
                        }
                    />
                </div>
            </div>
            {unavailable && <InputError message={unavailable} />}
        </section>
    );
}
