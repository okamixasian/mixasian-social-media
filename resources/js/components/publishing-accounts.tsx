import { Facebook, Instagram, UserRound } from 'lucide-react';
import InputError from '@/components/input-error';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import { platforms } from '@/types/client-content';
import type {
    ClientPlatform,
    MetaSummary,
    MetaProfilePictures,
} from '@/types/client-content';
export function PublishingAccounts({
    connection,
    accountPictures,
    processing,
    locked = false,
    value,
    onChange,
    error,
}: {
    connection: MetaSummary | null;
    accountPictures?: MetaProfilePictures | null;
    processing: boolean;
    locked?: boolean;
    value: ClientPlatform[];
    onChange: (platforms: ClientPlatform[]) => void;
    error?: string;
}) {
    const initials = useInitials();
    return (
        <fieldset className="grid gap-2">
            <legend className="mb-2 text-sm font-medium">
                Publishing accounts
            </legend>
            <div className="grid gap-2 lg:grid-cols-2">
                {platforms.map(({ key, label }) => {
                    const isFacebook = key === 'facebook';
                    const PlatformIcon = isFacebook ? Facebook : Instagram;
                    const name = isFacebook
                        ? connection?.facebook_page_name
                        : connection?.instagram_username;
                    const pictureUrl = isFacebook
                        ? accountPictures?.facebook_profile_picture_url
                        : accountPictures?.instagram_profile_picture_url;
                    const checked = value.includes(key);
                    if (locked && !checked) return null;

                    return (
                        <Label
                            key={key}
                            data-selected={checked}
                            data-disabled={processing || locked}
                            className="flex min-w-0 cursor-pointer items-center gap-2.5 rounded-lg border p-2.5 leading-tight hover:bg-hover-surface data-[disabled=true]:cursor-not-allowed data-[disabled=true]:opacity-60 data-[selected=true]:border-primary/50 data-[selected=true]:bg-primary/10"
                        >
                            <span
                                aria-hidden="true"
                                className="relative shrink-0"
                            >
                                <Avatar className="size-10">
                                    <AvatarImage
                                        src={pictureUrl ?? undefined}
                                        alt=""
                                        className="object-cover"
                                        referrerPolicy="no-referrer"
                                    />
                                    <AvatarFallback className="text-xs text-muted-foreground">
                                        {name ? (
                                            initials(name)
                                        ) : (
                                            <UserRound className="size-4" />
                                        )}
                                    </AvatarFallback>
                                </Avatar>
                                <span
                                    className={cn(
                                        'absolute -right-0.5 -bottom-0.5 grid size-5 place-items-center rounded-full text-white ring-2 ring-background',
                                        isFacebook
                                            ? 'bg-[#0866ff]'
                                            : 'bg-[#b5246e]',
                                    )}
                                >
                                    <PlatformIcon className="size-3" />
                                </span>
                            </span>
                            <span className="grid min-w-0 flex-1 gap-0.5 wrap-anywhere">
                                <span>{label}</span>
                                {name && (
                                    <span className="text-xs font-normal text-muted-foreground">
                                        {isFacebook ? name : '@' + name}
                                    </span>
                                )}
                            </span>
                            <Checkbox
                                checked={checked}
                                onCheckedChange={(next) =>
                                    onChange(
                                        next
                                            ? [...value, key]
                                            : value.filter(
                                                  (item) => item !== key,
                                              ),
                                    )
                                }
                                disabled={processing || locked}
                            />
                        </Label>
                    );
                })}
            </div>
            <InputError message={error} />
        </fieldset>
    );
}
