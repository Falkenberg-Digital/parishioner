import type { Auth } from '@/types/auth';
import type { TenantIdentity } from '@/types/tenant';
import type { Formatting } from '@/lib/format';
import type { SessionDeadlines } from '@/lib/session';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(
            pattern: string,
            options?: { eager?: boolean },
        ) => Record<string, T>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            /** The version of the running release, or development (ADR-0107). */
            version: string;
            i18n: {
                locale: string;
                messages: Record<string, string>;
                language: string;
                languages: string[];
            };
            tenant: TenantIdentity | null;
            /** The name of the tenant of the host, also before sign-in (ADR-0091). */
            tenantName: string | null;
            /** The lists the account marked as favourites (FR-LST-021). */
            favourites?: { id: number; name: string }[];
            /** Unread notices and unseen release notes of the account (ADR-0096). */
            waiting?: import('@/lib/navigation').Waiting | null;
            /** The traffic lights of the account, for the bar of the header (FR-LST-071). */
            trafficLights?: import('@/lib/lights').BarLight[];
            formatting: Formatting;
            session: SessionDeadlines | null;
            [key: string]: unknown;
        };
    }
}
