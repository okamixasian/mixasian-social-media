import type { ClientPlatform, ContentFormat } from '@/types/client-content';

export type ScheduleItem = {
    id: number;
    caption: string | null;
    format: ContentFormat;
    status: string;
    platforms: ClientPlatform[];
    clientName: string;
    time: string;
    scheduledAt: string;
    detailsUrl: string;
};

export type ScheduleDay = {
    date: string;
    name: string;
    label: string;
    items: ScheduleItem[];
};

export type ScheduleWeek = {
    start: string;
    previous: string;
    next: string;
    today: string;
    label: string;
};

export type ScheduleFilters = {
    client: number | null;
    platform: ClientPlatform | 'all';
};

export type SchedulePageProps = {
    week: ScheduleWeek;
    days: ScheduleDay[];
    clients: { id: number; name: string }[];
    filters: ScheduleFilters;
};
