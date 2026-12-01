/** The panel's groups by area of HR, in the sidebar's order. */
export type AreaKey =
    | 'people'
    | 'talent'
    | 'time'
    | 'pay'
    | 'compliance'
    | 'listening'
    | 'company';

/**
 * What each group of the panel is called, as the sidebar heads it and the trails name it («Tiempo › Vacaciones»). The
 * company's own daily pages (Panel, Pendientes) go without a heading.
 */
export const NAV_GROUPS: Record<AreaKey, string> = {
    people: 'Personas',
    talent: 'Talento',
    time: 'Tiempo',
    pay: 'Pagos',
    compliance: 'Cumplimiento',
    listening: 'Escucha',
    company: 'Empresa',
};
