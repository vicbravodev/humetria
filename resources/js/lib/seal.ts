/** Where a seal «hecho con humetría» that links was: the only thing its address says (never whose page it was). */
export type SealSurface =
    | 'portal'
    | 'encuesta-fin'
    | 'empleos'
    | 'reporte'
    | 'denuncias'
    | 'login'
    | 'verificacion';

/** The landing, measured as a visit the seal brought (`utm_source=sello`), by surface. */
export function sealUrl(surface: SealSurface): string {
    const query = new URLSearchParams({
        utm_source: 'sello',
        utm_medium: 'producto',
        utm_campaign: 'hecho-con',
        utm_content: surface,
    });

    return `/?${query.toString()}`;
}
