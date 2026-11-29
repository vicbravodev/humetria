import type { RecruitmentSettingsTab } from '@/types';

/** A period in months as RH reads it: «6 meses», «1 año», «2 años», «18 meses». */
export function monthsLabel(months: number): string {
    if (months % 12 === 0) {
        const years = months / 12;

        return years === 1 ? '1 año' : `${years} años`;
    }

    return months === 1 ? '1 mes' : `${months} meses`;
}

/** When the rejection email leaves: «Al momento» or «24 horas después». */
export function delayLabel(hours: number): string {
    if (hours === 0) {
        return 'Al momento';
    }

    return hours === 1 ? '1 hora después' : `${hours} horas después`;
}

/**
 * The tabs of the settings, in order, with what each counts: the catalogs their entries in use, the emails how many, and
 * the people marked as hiring managers.
 */
export function settingsTabs(
    catalogEntries: number,
    emails: number,
    hiringManagers: number,
): { key: RecruitmentSettingsTab; label: string; count?: number }[] {
    return [
        { key: 'general', label: 'General' },
        { key: 'catalogs', label: 'Catálogos', count: catalogEntries },
        { key: 'emails', label: 'Correos', count: emails },
        { key: 'process', label: 'Proceso' },
        {
            key: 'hiring',
            label: 'Jefes que contratan',
            count: hiringManagers,
        },
        { key: 'careers', label: 'Página de empleos' },
    ];
}
