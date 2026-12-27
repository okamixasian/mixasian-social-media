import { usePage } from '@inertiajs/react';
import {
    createContext,
    useContext,
    useEffect,
    useMemo,
    useRef,
    useState,
} from 'react';
import type { PropsWithChildren } from 'react';
import type {
    ClientProfilePictureEntry,
    MetaProfilePictures,
} from '@/types/client-content';

type LoadedPictures = {
    account: string;
    source: ClientProfilePictureEntry;
    pictures: MetaProfilePictures;
};

const ClientAvatarContext = createContext<
    Record<
        number,
        { pictures?: MetaProfilePictures; loading: boolean } | undefined
    >
>({});

function loadPicture(
    next: string | null | undefined,
    current: string | null = null,
): Promise<string | null> {
    if (!next || next === current) {
        return Promise.resolve(current);
    }

    return new Promise((resolve) => {
        const image = new window.Image();
        image.referrerPolicy = 'no-referrer';
        image.onload = () => resolve(next);
        image.onerror = () => resolve(current);
        image.src = next;
    });
}

export function ClientProfilePicturesProvider({ children }: PropsWithChildren) {
    const { sidebarClients, clientProfilePictures } = usePage().props;
    const cache = useRef<Record<number, LoadedPictures>>({});
    const [displayed, setDisplayed] = useState<Record<number, LoadedPictures>>(
        {},
    );

    useEffect(() => {
        let active = true;
        const accounts = new Map(
            sidebarClients.map((client) => [client.id, client]),
        );
        const visible = Object.entries(cache.current).filter(
            ([id, entry]) =>
                accounts.get(Number(id))?.avatar_key === entry.account,
        );

        if (visible.length !== Object.keys(cache.current).length) {
            cache.current = Object.fromEntries(visible);
            setDisplayed(cache.current);
        }

        for (const { id, avatar_key, avatar_revision } of sidebarClients) {
            const source = clientProfilePictures?.[id];
            if (!avatar_key || !source || source.revision !== avatar_revision) {
                continue;
            }

            const current = cache.current[id];
            const next = source.pictures;
            if (
                current?.source.revision === source.revision &&
                current.source.pictures?.facebook_profile_picture_url ===
                    next?.facebook_profile_picture_url &&
                current.source.pictures?.instagram_profile_picture_url ===
                    next?.instagram_profile_picture_url
            ) {
                continue;
            }

            void Promise.all([
                loadPicture(
                    next?.facebook_profile_picture_url,
                    current?.pictures.facebook_profile_picture_url,
                ),
                loadPicture(
                    next?.instagram_profile_picture_url,
                    current?.pictures.instagram_profile_picture_url,
                ),
            ]).then(([facebook, instagram]) => {
                if (!active) {
                    return;
                }

                cache.current = {
                    ...cache.current,
                    [id]: {
                        account: avatar_key,
                        source,
                        pictures: {
                            facebook_profile_picture_url: facebook,
                            instagram_profile_picture_url: instagram,
                        },
                    },
                };
                setDisplayed(cache.current);
            });
        }

        return () => {
            active = false;
        };
    }, [clientProfilePictures, sidebarClients]);

    const avatars = useMemo(
        () =>
            Object.fromEntries(
                sidebarClients.map((client) => {
                    const entry = displayed[client.id];
                    const pictures =
                        entry?.account === client.avatar_key
                            ? entry.pictures
                            : undefined;

                    return [
                        client.id,
                        {
                            pictures,
                            loading:
                                client.avatar_revision !== null &&
                                pictures === undefined,
                        },
                    ];
                }),
            ),
        [displayed, sidebarClients],
    );

    return (
        <ClientAvatarContext value={avatars}>{children}</ClientAvatarContext>
    );
}

export function useClientProfilePictures(clientId: number) {
    return useContext(ClientAvatarContext)[clientId];
}
