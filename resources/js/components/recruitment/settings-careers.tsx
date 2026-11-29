import { BadgeCheck, Gift, Hash, ListOrdered, Quote } from 'lucide-react';
import ProgressBar from '@/components/humetria/progress-bar';
import SettingsCareersCoverRow from '@/components/recruitment/settings-careers-cover-row';
import SettingsCareersListRow from '@/components/recruitment/settings-careers-list-row';
import type { CareersListCopy } from '@/components/recruitment/settings-careers-list-row';
import SettingsCareersLocations from '@/components/recruitment/settings-careers-locations';
import SettingsCareersPhotosRow from '@/components/recruitment/settings-careers-photos-row';
import SettingsCareersProposalRow from '@/components/recruitment/settings-careers-proposal-row';
import { careersItems, sectionsText } from '@/lib/recruitment/careers';
import type { CareersListName } from '@/lib/recruitment/careers';
import type {
    CareersContent,
    CareersLocationRow,
    CareersPhoto,
    Paginated,
} from '@/types';

const LISTS: Record<CareersListName, CareersListCopy> = {
    facts: {
        icon: Hash,
        title: 'Datos breves',
        description:
            'Tres cifras que dicen quiénes son: cuántas personas, cuántos centros, desde cuándo.',
        add: 'Agregar dato',
        noun: 'dato',
    },
    values: {
        icon: BadgeCheck,
        title: 'Valores',
        description:
            'Lo que cumplen cada día, con un ejemplo concreto. Hasta cuatro.',
        add: 'Agregar valor',
        noun: 'valor',
    },
    benefits: {
        icon: Gift,
        title: 'Prestaciones generales',
        description:
            'Las de todo el personal, además de la ley. Cada vacante agrega las suyas.',
        add: 'Agregar prestación',
        noun: 'prestación',
    },
    testimonials: {
        icon: Quote,
        title: 'Testimonios',
        description:
            'Lo que dice alguien que trabaja aquí, con su nombre y puesto. Solo se publica con su permiso.',
        add: 'Agregar testimonio',
        noun: 'testimonio',
    },
    steps: {
        icon: ListOrdered,
        title: 'Pasos del proceso',
        description:
            'Qué pasa después de postularse y cuánto tarda cada paso. Empiezan con los cuatro de Humetría.',
        add: 'Agregar paso',
        noun: 'paso',
    },
};

/**
 * What the public careers page says of the company, section by section: a section with nothing is hidden there. Whoever
 * sees recruitment reads it; whoever configures it writes it.
 */
export default function SettingsCareers({
    content,
    photos,
    locations,
    canManage,
}: {
    content: CareersContent;
    photos: CareersPhoto[];
    locations: Paginated<CareersLocationRow>;
    canManage: boolean;
}) {
    const list = (name: CareersListName) => (
        <SettingsCareersListRow
            list={name}
            items={careersItems(content, name)}
            copy={LISTS[name]}
            canManage={canManage}
        />
    );

    return (
        <div className="flex max-w-[960px] flex-col gap-8">
            <div className="grid gap-2.5 card p-6">
                <p className="font-semibold">
                    {sectionsText(content.sections, content.totalSections)}
                </p>
                <ProgressBar
                    value={content.sections}
                    max={content.totalSections}
                    label="Secciones de la página de empleos con contenido"
                />
                <p className="text-sm text-muted-foreground">
                    La página muestra solo las secciones con contenido. Sin
                    ninguna, enseña tu marca, tus vacantes y los pasos del
                    proceso.
                </p>
            </div>
            <div className="flex flex-col gap-7 card p-6 [&>section:first-child]:border-t-0 [&>section:first-child]:pt-0">
                <SettingsCareersCoverRow
                    coverUrl={content.coverUrl}
                    canManage={canManage}
                />
                <SettingsCareersProposalRow
                    headline={content.headline}
                    pitch={content.pitch}
                    canManage={canManage}
                />
                {list('facts')}
                {list('values')}
                {list('benefits')}
                <SettingsCareersPhotosRow
                    photos={photos}
                    canManage={canManage}
                />
                {list('testimonials')}
                {list('steps')}
            </div>
            <SettingsCareersLocations
                locations={locations}
                canManage={canManage}
            />
        </div>
    );
}
