import type { Paginated } from '@/types/demos';

/** One thing that waits for the person in Pendientes, as the page shows it. */
export type PendingRow = {
    /** 'vacations' | 'expenses' | 'attendance' | 'onboarding' | 'recruitment' | 'complaints' | 'telework' | 'screenings' | 'channels' | 'signups' */
    tool: string;
    /** «Solicitud de 5 días (15 al 19 dic)» */
    title: string;
    /** «Mariana López» or «Folio Q-0142» */
    subject: string | null;
    /** «Planta Apodaca» */
    detail: string | null;
    /** How long it has waited: «hoy», «ayer», «hace 3 días». */
    since: string;
    /** When it falls due: «Vence mañana», «Vence el 3 dic»; null when it has no due day. */
    dueOn: string | null;
    /** Where it is resolved. */
    href: string;
    /** «Revisar», «Aprobar», «Acusar recibo» */
    action: string;
};

export type PendingProps = {
    items: Paginated<PendingRow>;
    /** What waits in each tool that applies to the person, by tool. */
    counts: Record<string, number>;
    /** The tool chosen; null for «Todo». */
    tool: string | null;
};

/** How many things wait for the person in Pendientes, for the menu. */
export type PendingCount = { count: number };
