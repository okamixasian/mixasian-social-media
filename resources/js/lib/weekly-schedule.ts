import type { ScheduleDay } from '@/types/client-content';

export const dailyTimeLimit = 22;

export function addWeeklyTime(
    days: ScheduleDay[],
    time: string,
    enableAll: boolean,
) {
    const fullDays = days.flatMap(({ times }, index) =>
        times.length >= dailyTimeLimit && !times.includes(time) ? [index] : [],
    );

    if (fullDays.length) return { days, fullDays };

    return {
        days: days.map(({ enabled, times }) => ({
            enabled: enabled || enableAll,
            times: [...new Set([...times, time])].sort(),
        })),
        fullDays,
    };
}
