import {
    Building,
    Contact,
    Ear,
    Hourglass,
    type LucideIcon,
    Scale,
    Wallet,
} from 'lucide-react';

/** The panel's groups by area of HR, in the sidebar's order. */
export type AreaKey =
    | 'people'
    | 'time'
    | 'pay'
    | 'compliance'
    | 'listening'
    | 'company';

/**
 * What each group of the panel is called, as the sidebar heads it and the trails name it («Tiempo › Vacaciones»). The
 * company's own daily pages (Panel, Pendientes) go without a heading. Reclutamiento lives under Personas: a group of one
 * tool was a fold to open for a single link.
 */
export const NAV_GROUPS: Record<AreaKey, string> = {
    people: 'Personas',
    time: 'Tiempo',
    pay: 'Pagos',
    compliance: 'Cumplimiento',
    listening: 'Escucha',
    company: 'Empresa',
};

/**
 * Each group's icon, so a folded group reads as an entry beside Panel and Pendientes. None repeats one of its tools'
 * (Personas is not Empleados' Users) nor the console's Building2.
 */
export const NAV_GROUP_ICONS: Record<AreaKey, LucideIcon> = {
    people: Contact,
    time: Hourglass,
    pay: Wallet,
    compliance: Scale,
    listening: Ear,
    company: Building,
};
