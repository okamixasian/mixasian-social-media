import { Facebook, Instagram, UserRound } from 'lucide-react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import type {
    ClientPlatform,
    MetaProfilePictures,
} from '@/types/client-content';

export function PublishingAccountAvatar({
    platform,
    name,
    pictures,
}: {
    platform: ClientPlatform;
    name?: string;
    pictures?: MetaProfilePictures | null;
}) {
    const initials = useInitials();
    const isFacebook = platform === 'facebook';
    const PlatformIcon = isFacebook ? Facebook : Instagram;
    const pictureUrl = isFacebook
        ? pictures?.facebook_profile_picture_url
        : pictures?.instagram_profile_picture_url;

    return (
        <span aria-hidden="true" className="relative shrink-0">
            <Avatar className="size-10">
                <AvatarImage
                    src={pictureUrl ?? undefined}
                    alt=""
                    className="object-cover"
                    referrerPolicy="no-referrer"
                />
                <AvatarFallback className="text-xs text-muted-foreground">
                    {name ? initials(name) : <UserRound className="size-4" />}
                </AvatarFallback>
            </Avatar>
            <span
                className={cn(
                    'absolute -right-0.5 -bottom-0.5 grid size-5 place-items-center rounded-full text-white ring-2 ring-background',
                    isFacebook ? 'bg-[#0866ff]' : 'bg-[#b5246e]',
                )}
            >
                <PlatformIcon className="size-3" />
            </span>
        </span>
    );
}
