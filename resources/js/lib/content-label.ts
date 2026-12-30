import type { ClientDraft, ContentFormat } from '@/types/client-content';

const formatNames = { feed: 'Feed', reels: 'Reel', story: 'Story' };

export function contentLabel({
    format,
    caption,
}: {
    format: ContentFormat;
    caption: string | null;
}) {
    const text = caption?.trim().replace(/\s+/gu, ' ');
    if (!text) return formatNames[format];

    const characters = Array.from(text);
    return characters.length > 80
        ? characters.slice(0, 79).join('') + '…'
        : text;
}

export function publicationStatus(status: string) {
    switch (status) {
        case 'pending':
            return 'scheduled';
        case 'review':
            return 'needs_review';
        case 'waiting':
        case 'sending':
            return 'waiting_for_confirmation';
        default:
            return status;
    }
}

export function publicationSummary(
    item: Pick<ClientDraft, 'status' | 'platforms' | 'publications'>,
) {
    const targets = item.platforms.map((platform) => {
        const result = item.publications.find(
            (entry) => entry.platform === platform,
        );
        return {
            platform,
            status: result ? publicationStatus(result.status) : null,
        };
    });

    // A shared schedule exposes the item status only.
    const first = targets[0]?.status;
    const status = targets.every((target) => target.status === first)
        ? (first ?? item.status)
        : null;

    return { status, targets };
}
