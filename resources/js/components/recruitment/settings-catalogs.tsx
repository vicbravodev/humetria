import SettingsCatalogTable from '@/components/recruitment/settings-catalog-table';
import type {
    Paginated,
    RecruitmentCatalog,
    RecruitmentCatalogEntry,
} from '@/types';

type CatalogCopy = {
    key: RecruitmentCatalog;
    title: string;
    add: string;
    description: string;
};

const REASONS: CatalogCopy = {
    key: 'rejection-reasons',
    title: 'Motivos de rechazo',
    add: 'Nuevo motivo',
    description:
        'RH elige uno al rechazar una postulación. Nunca lo ve el candidato.',
};

const SOURCES: CatalogCopy = {
    key: 'sources',
    title: 'Fuentes',
    add: 'Nueva fuente',
    description:
        'De dónde llegó cada candidato, para saber qué canal te trae a quien contratas.',
};

/** The two catalogs of the company: why an application is rejected and where candidates come from. */
export default function SettingsCatalogs({
    reasons,
    sources,
    canManage,
}: {
    reasons: Paginated<RecruitmentCatalogEntry>;
    sources: Paginated<RecruitmentCatalogEntry>;
    canManage: boolean;
}) {
    return (
        <div className="grid max-w-[960px] gap-10">
            <SettingsCatalogTable
                catalog={REASONS}
                entries={reasons}
                canManage={canManage}
            />
            <SettingsCatalogTable
                catalog={SOURCES}
                entries={sources}
                canManage={canManage}
            />
        </div>
    );
}
