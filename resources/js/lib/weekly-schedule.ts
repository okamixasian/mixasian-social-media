import type { ScheduleDay } from '@/types/client-content';

export const dailyTimeLimit = 22;

export function normalizeWeeklyTime(value: string) {
    const trimmed = value.trim();

    return /^\d{2}:\d{2}:\d{2}$/.test(trimmed) ? trimmed.slice(0, 5) : trimmed;
}

export function addWeeklyTime(
    days: ScheduleDay[],
    time: string,
    enableAll: boolean,
) {
    const normalized = normalizeWeeklyTime(time);
    const fullDays = days.flatMap(({ times }, index) =>
        times.length >= dailyTimeLimit && !times.includes(normalized)
            ? [index]
            : [],
    );

    if (fullDays.length) return { days, fullDays };

    return {
        days: days.map(({ enabled, times }) => ({
            enabled: enabled || enableAll,
            times: [...new Set([...times, normalized])].sort(),
        })),
        fullDays,
    };
}
