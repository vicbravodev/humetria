/**
 * The centers RH enables for a person besides their own (criterio 4.2): at most three, each once, never their base. The
 * server says the same; this only keeps the field from offering what it would refuse.
 */

import type { Option } from '@/lib/option-search';

export const MAX_EXTRA_CENTERS = 3;

/** The centers chosen after picking one: the base, one already there or a fourth leave them as they were. */
export function addExtraCenter(
    chosen: readonly Option[],
    center: Option,
    base: string,
): Option[] {
    return center.value === base ||
        chosen.length >= MAX_EXTRA_CENTERS ||
        chosen.some((option) => option.value === center.value)
        ? [...chosen]
        : [...chosen, center];
}

/** The options worth offering: neither the base nor a center already chosen. */
export function notBase(
    options: readonly Option[],
    base: string,
    chosen: readonly Option[],
): Option[] {
    return options.filter(
        (option) =>
            option.value !== base &&
            !chosen.some((one) => one.value === option.value),
    );
}

/** «Además de Planta Norte, puede marcar en 2 centros.» */
export function extraCentersCaption(
    centers: readonly Option[],
    base: string,
): string {
    if (centers.length === 0) {
        return `Solo marca en ${base}, su centro.`;
    }

    return `Además de ${base}, puede marcar en ${centers.length} ${centers.length === 1 ? 'centro' : 'centros'}.`;
}

/** What «Hoy de visita» of a center says over its list: who may mark here from other centers (criterio 4.2). */
export function visitorsCaption(enabled: number): string {
    if (enabled === 0) {
        return 'Ya nadie de otro centro puede marcar aquí; quien marcó hoy sigue en la lista.';
    }

    return enabled === 1
        ? '1 persona de otro centro puede marcar aquí con las reglas de este centro; su semana va en el reporte de su centro.'
        : `${enabled} personas de otros centros pueden marcar aquí con las reglas de este centro; su semana va en el reporte de su centro.`;
}
