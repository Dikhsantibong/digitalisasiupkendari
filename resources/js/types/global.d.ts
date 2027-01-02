import type { Auth } from '@/types/auth';

declare module 'react' {
    // eslint-disable-next-line @typescript-eslint/no-unused-vars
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
            notifications: {
                unread: number;
                push_public_key: string | null;
                push_configured?: boolean;
            };
            maintenance?: {
                enabled: boolean;
                title?: string;
                message?: string;
                estimated_end?: string | null;
                enabled_at?: string | null;
            };
            announcements?: Array<{
                id: number;
                token: string;
                title: string;
                content_type: 'text' | 'image' | 'both';
                message: string | null;
                image_url: string | null;
                tone: 'info' | 'warning' | 'danger' | 'success';
                starts_at: string | null;
                ends_at: string | null;
            }>;
            /** The foto eviden that are not wajib (Pengaturan Eviden); read it with useEvidenceRequired(). */
            optionalEvidence?: string[];
            /** Super Admin only: active units for the phone review bar (null otherwise). */
            reviewUnits?: Array<{ id: number; name: string }> | null;
            [key: string]: unknown;
        };
    }
}
