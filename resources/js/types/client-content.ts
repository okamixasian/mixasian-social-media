import type { BulkDraftSummary } from '@/lib/bulk-schedule';
import type { PageData } from '@/components/workspace-page';

export const weekdays = [
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
    'Sunday',
];

const images = 'image/jpeg,image/png,image/webp';

export const formats = {
    feed: {
        label: 'Feed',
        accept: images,
        help: 'Up to 10 images, 8 MB each.',
        multiple: true,
    },
    reels: {
        label: 'Reels',
        accept: 'video/mp4',
        help: 'One portrait MP4 video.',
        multiple: false,
    },
    story: {
        label: 'Story',
        accept: images + ',video/mp4',
        help: 'One portrait image or MP4 video.',
        multiple: false,
    },
};

export type ContentFormat = keyof typeof formats;
export type ClientTab =
    | 'publish'
    | 'content'
    | 'detail'
    | 'settings'
    | 'meta'
    | 'insight'
    | 'reports';
export type ClientPlatform = 'facebook' | 'instagram';
export type ClientSummary = {
    id: number;
    name: string;
    is_active: boolean;
    report_timezone?: string | null;
};
export type MetaSummary = {
    facebook_page_name: string;
    instagram_username: string;
    needs_reconnect: boolean;
};
export type ClientAccountSummary = Pick<ClientSummary, 'id' | 'name'> & {
    meta_connection: Pick<
        MetaSummary,
        'facebook_page_name' | 'instagram_username'
    > | null;
};
export type SidebarClient = ClientAccountSummary & {
    can_restore: boolean;
    avatar_key: string | null;
    avatar_revision: string | null;
};
export type MetaAccountDetails = MetaSummary & {
    facebook_page_id: string;
    instagram_account_id: string;
    checked_at: string;
    facebook_profile_picture_url: string | null;
    instagram_profile_picture_url: string | null;
};
export type MetaProfilePictures = Pick<
    MetaAccountDetails,
    'facebook_profile_picture_url' | 'instagram_profile_picture_url'
>;
export type ClientProfilePictureEntry = {
    revision: string;
    pictures: MetaProfilePictures | null;
};
export type MetaPairChoice = Pick<
    MetaAccountDetails,
    | 'facebook_page_id'
    | 'facebook_page_name'
    | 'instagram_account_id'
    | 'instagram_username'
    | 'facebook_profile_picture_url'
    | 'instagram_profile_picture_url'
>;

export type MetaActionSettings = {
    configured: boolean;
    choices: MetaPairChoice[];
};

export type MetaManagement = MetaActionSettings & {
    connection: MetaAccountDetails | null;
};
export type ContentAsset = { name: string; url: string; video: boolean };
export type ClientDraft = {
    id: number;
    format: ContentFormat;
    status: string;
    platforms: ClientPlatform[];
    caption: string | null;
    link_label: string | null;
    author: string | null;
    proposedAt: string | null;
    proposedAtIso: string | null;
    cancellation?: {
        scope: 'all' | ClientPlatform | null;
        reason: string | null;
        version: string;
    } | null;
    canPublish: boolean;
    canReschedule: boolean;
    canEditScheduled: boolean;
    insightUrl?: string | null;
    publications: {
        platform: ClientPlatform;
        accountName: string | null;
        status: string;
        postId: string | null;
        refreshId?: number | null;
        coverMessage?: string | null;
        error: string | null;
    }[];
    media: ContentAsset[];
    coverUrl: string | null;
    music: Pick<ContentAsset, 'name' | 'url'> | null;
    musicVideoReady?: boolean;
};

export type Slot = {
    time: string;
    slot: string;
    available: boolean;
    content: ClientDraft;
};
export type ClientScheduleLayout = 'list' | 'schedule';
export type ClientScheduleContext = {
    date: string;
    view: 'week' | 'month';
    layout?: ClientScheduleLayout | null;
};
export type ClientAgenda = ClientScheduleContext & {
    today: string;
    end: string;
    start: string;
    previous: string;
    next: string;
    label: string;
    days: {
        date: string;
        day: string;
        dayNumber: string;
        month: string;
        slots: Slot[];
    }[];
};
export type InsightStatus =
    | 'ready'
    | 'pending'
    | 'unavailable'
    | 'reconnect'
    | 'error'
    | 'missing_id';
type InsightMetric = 'reach' | 'views' | 'interactions';
export type InsightPost = {
    id: number;
    caption: string | null;
    format: ContentFormat;
    platform: ClientPlatform;
    publishedAt: string | null;
    updatedAt: string | null;
    thumbnail: string | null;
    permalink: string | null;
    status: InsightStatus;
    metrics: Record<InsightMetric, number | null>;
};
export type ClientInsights = {
    period: '7' | '30' | '90' | 'all';
    platform: ClientPlatform | 'all';
    summaries: {
        platform: ClientPlatform;
        published: number;
        updatedAt: string | null;
        statuses: Partial<Record<InsightStatus, number>>;
        metrics: Record<
            InsightMetric,
            { value: number | null; available: number }
        >;
        top: InsightPost[];
    }[];
    detail:
        | (Pick<InsightPost, 'id' | 'caption' | 'format'> & {
              publications: InsightPost[];
          })
        | null;
};

export type ClientWorkspace = {
    client: ClientSummary;
    reportTimezones?: string[] | null;
    canManage: boolean;
    canShareSchedule: boolean;
    directMediaUpload: boolean;
    tab: ClientTab;
    insights?: ClientInsights | null;
    connection: MetaSummary | null;
    publishAccountPictures?: MetaProfilePictures | null;
    metaManagement: MetaManagement | null;
    metaActions: MetaActionSettings | null;
    selectedDraft: ClientDraft | null;
    draftUnavailable: boolean;
    selectedPreview: ClientDraft | null;
    agenda: ClientAgenda | null;
    bulkDraftSummary: BulkDraftSummary | null;
    contents: PageData<ClientDraft> | null;
};

export const platforms = [
    { key: 'facebook', label: 'Facebook' },
    { key: 'instagram', label: 'Instagram' },
] as const;

export function contentTargets(
    item: ClientDraft,
    connection: MetaSummary | null,
) {
    const connectedNames = {
        facebook: connection?.facebook_page_name,
        instagram: connection ? '@' + connection.instagram_username : undefined,
    };

    return platforms
        .filter(({ key }) => item.platforms.includes(key))
        .map(({ key, label }) => {
            const publication = item.publications.find(
                ({ platform }) => platform === key,
            );

            return {
                key,
                label,
                name: publication
                    ? publication.accountName
                    : connectedNames[key],
                publication,
            };
        });
}
