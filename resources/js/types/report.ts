export type ReportPlatform = 'facebook' | 'instagram';

export type ReportGroupStatus =
    | 'processing'
    | 'needs_review'
    | 'ready_to_download'
    | 'no_report_yet';

export type ReportClientOption = {
    id: number;
    name: string;
    is_active: boolean;
    report_timezone: string | null;
    meta_connected: boolean;
    facebook_page_name: string | null;
    instagram_username: string | null;
};

export type ReportVersionSummary = {
    id: number;
    version_no: number;
    origin: string;
    pdf_state: string;
    page_count?: number | null;
    file_size?: number | null;
    created_at: string | null;
    expires_at: string;
};

export type ReportGroup = {
    report_id: number;
    client_id: number;
    client_name: string;
    start_date: string;
    end_date: string;
    status: ReportGroupStatus;
    latest_run: {
        id: number;
        state: string;
        stage: string;
        error_code: string | null;
        is_provisional: boolean;
        updated_at: string | null;
    } | null;
    versions: ReportVersionSummary[];
};

export type ReportMetricFact = {
    id: string;
    platform: ReportPlatform;
    metric: string;
    label: string;
    value: number | null;
    previous_value: number | null;
    change_percent: number | null;
    change_direction: 'up' | 'down' | 'stable' | 'na';
    unit: 'count' | 'percent';
    scope: 'organic' | 'total' | 'unknown';
    status: 'measured' | 'limited' | 'empty' | 'failed';
    reason: string | null;
    measured_at: string | null;
    sample?: number | null;
    population?: number | null;
};

export type ReportFormatStat = {
    format: string;
    label: string;
    count: number;
    measured_count: number;
    total_views: number | null;
    average_views: number | null;
};

export type ReportRankedItem = {
    external_id: string;
    platform: ReportPlatform;
    format: string;
    published_at: string;
    measured_at: string | null;
    permalink: string;
    excerpt: string | null;
    value: number;
    scope: 'organic' | 'paid';
};

export type ReportEvidence = {
    is_provisional?: boolean;
    metrics?: Record<ReportPlatform, ReportMetricFact[]>;
    formats?: Record<ReportPlatform, ReportFormatStat[]>;
    stories?: ReportFormatStat | null;
    ranking?: {
        organic: Record<ReportPlatform, ReportRankedItem[]>;
        ads: Record<ReportPlatform, ReportRankedItem[]>;
        reasons?: Record<string, string | null>;
    };
    sources?: Array<{
        platform: ReportPlatform;
        status: string;
        reason?: string | null;
        measured_at?: string | null;
    }>;
};
