import type { KioskHandoff } from '@/types/attendance';
import type { Auth } from '@/types/auth';
import type { SalaryImportSummary } from '@/types/compensation';
import type { DemoGuide } from '@/types/demo-guide';
import type { DemoShareLink } from '@/types/demos';
import type { FirstSteps } from '@/types/first-steps';
import type { InCourse } from '@/types/navigation';
import type { PendingCount } from '@/types/pending';
import type { LeaveImportSummary } from '@/types/leave-policy';
import type { EmployeeImportSummary } from '@/types/organization';
import type { KitQuestion } from '@/types/recruitment';
import type { ReportLink } from '@/types/results';
import type { PlatformNotice } from '@/types/announcements';
import type { Brand } from '@/types/brand';
import type { CurrentTenant, TenantSummary } from '@/types/tenancy';
import type { FlashToast } from '@/types/ui';
import type { ProofStep } from '@/types/worker-access';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }

    // Custom properties (`--sidebar-width`) are valid inline styles: typed here, never asserted.
    interface CSSProperties {
        [variable: `--${string}`]: string | number | undefined;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            /** Where to write to Humetria; null while none is configured. */
            support: { email: string | null };
            /** Humetría's social profiles for the landing footer: only the ones configured, always https. */
            social: {
                network: 'linkedin' | 'facebook' | 'instagram';
                url: string;
            }[];
            /** Where the landing's films and their posters live (R2's public bucket in production): `{filmsUrl}/{name}.webm`. */
            filmsUrl: string;
            auth: Auth;
            /** The superadmin working as auth.user; null outside an impersonation. */
            impersonator: string | null;
            /** Seconds before that entry as support ends by itself; only while impersonating. */
            impersonationLeft?: number | undefined;
            tenant: CurrentTenant | null;
            /** What Humetría tells the company now, a banner of its panel; only inside a company, and only when there is one. */
            platform_notice?: PlatformNotice;
            /** The user's first companies, for the switcher, and how many they have. */
            tenants: { data: TenantSummary[]; total: number };
            /** The company's campaigns in course and how close the soonest is to its last day; null outside a company. */
            inCourse: InCourse | null;
            /** How many things wait for the person in Pendientes: only inside a company (absent elsewhere, so Node's SSR contract keeps its keys), and loaded after the page (absent until it arrives: read it with usePendingCount); null when no tool sends them anything. */
            pending?: PendingCount | null;
            /** Whether some source of Pendientes applies to the person, with the page (unlike `pending`), so the menu draws the entry before its count; only inside a company (read it with useNavTenant). */
            pending_inbox?: boolean;
            /** Whether Asistencia offers «Horas extra» (somebody asks to authorize overtime): loaded with `pending`, absent until it arrives (read it with useNavTenant). */
            attendance_overtime?: boolean;
            /** The owner's guided tour of the company; null for anyone else, outside a company, once finished or when switched off. */
            firstSteps: FirstSteps | null;
            /** The guide of the demo session the superadmin presents; null for anyone else, outside the demo or without a session. */
            demoGuide: DemoGuide | null;
            /** Whether the company of the page is the demo: then every page, its reports above all, carries the «DEMO» mark. */
            demo: boolean;
            /** White label: the logo, name and accent of the company of the page; null outside one, absent on the pages that share almost nothing (the public channel, the workers' page). */
            brand?: Brand | null;
            sidebarOpen: boolean;
            /** Unread WhatsApp conversations, for the console's menu: only to whoever attends them, loaded after the page; null while WhatsApp is off and none was ever held (read it with useConversationsUnread). */
            conversations?: { unread: number } | null;
            /** Whether the console tells the person in the browser when that count goes up: only its poll asks for it. */
            conversationNotices?: { browser: boolean };
            [key: string]: unknown;
        };
        flashDataType: {
            toast?: FlashToast;
            /** The id of the demo request just stored, once, on the next landing visit: all the browser reports as a conversion. */
            lead?: { id: string };
            /** What a checked employees CSV would do, or its problems; see the import page. */
            import?: EmployeeImportSummary;
            /** What a checked file of opening balances would load, and why each other row cannot; see the vacations import. */
            leave_import?: LeaveImportSummary;
            /** The problems of a salaries CSV that was not imported, shown once; see the tabulator and the individual salaries. */
            salary_import?: SalaryImportSummary;
            /** A link to a report just opened, shown once: only its hash is kept. */
            reportLink?: ReportLink;
            /** The link of a QR screen just issued, shown once: only its hash is kept, and it opens once. */
            kioskLink?: string;
            /** How to take that screen to the tablet: its link's QR, and the code to type without a camera. */
            kioskHandoff?: KioskHandoff;
            /** The demo room's door, just opened: its address and QR, shown once (only its hash is kept). */
            doorLink?: DemoShareLink;
            /** The links of the demo's time-clock screens, one per center, just issued from the demo room, with their QR: shown once. */
            demoKioskLinks?: (DemoShareLink & { center: string })[];
            /** A badge for the center's tablet just issued, shown once to print it (criterio 5.5): only its hash is kept. */
            badge?: { code: string; name: string };
            /** The QR of that badge's plain code, drawn by the server, for the print. */
            badgeQr?: string;
            /** A person's link to enter and create their key, shown once to RH only when the person has no email; it works once, 48 h. */
            accessLink?: {
                name: string;
                url: string;
                code: string | null;
                /** The link as a QR (an SVG data URI), for the app's «Escanear invitación». */
                qr: string;
                /** Hours until the link stops working, when the page says so. */
                hours?: number;
            };
            /** A delicate form of the person was not taken: they prove it is them (this step) and it is sent again. */
            proofRequired?: ProofStep;
            /** «Redactar anuncio con IA»: a draft of the description, for RH to use or discard; nothing was saved. */
            adDraft?: string;
            /** «Proponer preguntas con IA»: questions for the kit with their four anchors, for RH to accept or edit; nothing was saved. */
            kitProposals?: KitQuestion[];
            /** «Áreas de oportunidad» of a closed vacancy: where its process got stuck, from counts only. */
            opportunities?: string[];
        };
    }
}

declare global {
    /** The Google tag's command queue (resources/views/partials/google-tag.blade.php): only on pages that load it. */
    type Gtag = (...command: unknown[]) => void;

    interface Window {
        gtag?: Gtag;
    }

    // Read by get-nonce (Radix scroll lock) to sign the <style> tags it injects.
    var __webpack_nonce__: string | undefined;
}
