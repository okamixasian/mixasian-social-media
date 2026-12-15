import { ScheduleCalendar } from '@/components/schedule-calendar';
import { ScheduleToolbar } from '@/components/schedule-toolbar';
import { WorkspacePage } from '@/components/workspace-page';
import type { SchedulePageProps } from '@/types/schedule';

export default function Schedule({
    week,
    days,
    clients,
    filters,
}: SchedulePageProps) {
    return (
        <WorkspacePage title="Schedule" subtitle={week.label + ' · WITA'}>
            <div className="grid min-w-0 gap-4">
                <ScheduleToolbar
                    week={week}
                    clients={clients}
                    filters={filters}
                />
                <ScheduleCalendar
                    days={days}
                    today={week.today}
                    filtered={
                        filters.client !== null || filters.platform !== 'all'
                    }
                />
            </div>
        </WorkspacePage>
    );
}

Schedule.layout = { showDesktopHeader: false };
