import { Facebook, Instagram } from 'lucide-react';
import { useClientProfilePictures } from '@/components/client-profile-pictures';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import type { MetaProfilePictures, MetaSummary } from '@/types/client-content';

type MetaAccountNames = Pick<
    MetaSummary,
    'facebook_page_name' | 'instagram_username'
>;

export function ClientAccountAvatars({
    clientId,
    clientName,
    connection,
    compact = false,
}: {
    clientId: number;
    clientName: string;
    connection: MetaAccountNames | null;
    compact?: boolean;
}) {
    const initials = useInitials();
    const { pictures, loading } = useClientProfilePictures(clientId) ?? {};

    if (!connection) {
        return (
            <span
                aria-hidden="true"
                className={cn(
                    'grid shrink-0 place-items-center rounded-full bg-accent',
                    compact ? 'size-7 text-[10px]' : 'size-8 text-xs',
                )}
            >
                {initials(clientName)}
            </span>
        );
    }

    return (
        <ClientMetaAvatars
            connection={connection}
            pictures={pictures}
            compact={compact}
            loading={loading}
        />
    );
}

export function ClientMetaAvatars({
    connection,
    pictures,
    compact = false,
    loading = false,
}: {
    connection: MetaAccountNames;
    pictures?: MetaProfilePictures;
    compact?: boolean;
    loading?: boolean;
}) {
    const initials = useInitials();
    const accounts = [
        {
            platform: 'facebook',
            name: connection.facebook_page_name,
            picture: pictures?.facebook_profile_picture_url,
            Icon: Facebook,
            badge: 'rounded-full bg-[#0866ff]',
        },
        {
            platform: 'instagram',
            name: connection.instagram_username,
            picture: pictures?.instagram_profile_picture_url,
            Icon: Instagram,
            badge: 'rounded-md bg-linear-to-tr from-[#c13584] via-[#e1306c] to-[#833ab4]',
        },
    ];

    return (
        <span
            aria-hidden="true"
            className={cn(
                'isolate flex shrink-0 py-0.5',
                compact ? '-space-x-2' : '-space-x-2.5',
            )}
        >
            {accounts.map(({ platform, name, picture, Icon, badge }) => (
                <span key={platform} className="relative first:z-10">
                    <Avatar
                        className={cn(
                            'border-2 border-card',
                            compact ? 'size-7' : 'size-9 sm:size-10',
                        )}
                    >
                        {picture && (
                            <img
                                key={picture}
                                data-slot="avatar-image"
                                src={picture}
                                alt=""
                                decoding="async"
                                className="absolute inset-0 size-full object-cover"
                                referrerPolicy="no-referrer"
                                onError={(event) => {
                                    event.currentTarget.style.display = 'none';
                                }}
                            />
                        )}
                        <AvatarFallback
                            className={cn(
                                'bg-accent text-accent-foreground',
                                compact ? 'text-[10px]' : 'text-xs',
                                loading && 'motion-safe:animate-pulse',
                            )}
                        >
                            {initials(name)}
                        </AvatarFallback>
                    </Avatar>
                    <span
                        className={cn(
                            'absolute right-0 bottom-0 grid place-items-center text-white ring-card',
                            compact
                                ? 'size-3 ring-1'
                                : 'size-4 ring-2 sm:size-[18px]',
                            badge,
                        )}
                    >
                        <Icon
                            className={cn(
                                'text-white',
                                compact ? 'size-2' : 'size-3',
                            )}
                        />
                    </span>
                </span>
            ))}
        </span>
    );
}
