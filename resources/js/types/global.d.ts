import type { Auth } from '@/types/auth';
import type {
    ClientProfilePictureEntry,
    SidebarClient,
} from '@/types/client-content';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            sidebarClients: SidebarClient[];
            clientProfilePictures?: Record<
                number,
                ClientProfilePictureEntry | undefined
            >;
            [key: string]: unknown;
        };
    }
}
