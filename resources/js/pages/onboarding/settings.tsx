import { Head, setLayoutProps } from '@inertiajs/react';
import { FileSearch, Plus } from 'lucide-react';
import { useState } from 'react';
import ClearFiltersAction from '@/components/humetria/clear-filters-action';
import EmptyState from '@/components/humetria/empty-state';
import PageHeader from '@/components/humetria/page-header';
import ReadOnlyNotice from '@/components/humetria/read-only-notice';
import SearchField from '@/components/humetria/search-field';
import RequirementDialog from '@/components/onboarding/requirement-dialog';
import RequirementTable from '@/components/onboarding/requirement-table';
import { Button } from '@/components/ui/button';
import { useQueryFilters } from '@/hooks/use-query-filters';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { requirementQuery } from '@/lib/hiring/onboarding-files';
import { onboardingTrail } from '@/lib/hiring/onboarding-trail';
import { index } from '@/routes/tenant/onboarding';
import { show } from '@/routes/tenant/onboarding/settings';
import type { DocumentRequirementRow, Paginated } from '@/types';

/**
 * «Ajustes de ingreso»: the documents the company asks of every new person. Whoever sees onboarding reads them; whoever
 * configures it adds, edits and archives. Composed like the settings of Reclutamiento (no artboard of its own).
 */
export default function OnboardingSettings({
    filters,
    requirements,
    canManage,
}: {
    filters: { q: string };
    requirements: Paginated<DocumentRequirementRow>;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const [adding, setAdding] = useState(false);
    const { text, type } = useQueryFilters(
        show.url(tenantSlug),
        filters,
        requirementQuery,
    );

    setLayoutProps({
        breadcrumbs: onboardingTrail(
            { title: 'Ingresos', href: index.url(tenantSlug) },
            'Ajustes',
        ),
    });

    return (
        <>
            <Head title="Ajustes de ingreso" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    caption="Ingresos"
                    title="Ajustes de ingreso"
                    description="Los documentos que se piden a cada persona nueva. La ley prohíbe pedir certificado de no embarazo, prueba de VIH o datos de salud reproductiva (LFT, art. 133, fr. XIV): el catálogo no los acepta."
                >
                    {canManage && (
                        <Button onClick={() => setAdding(true)}>
                            <Plus />
                            Nuevo documento
                        </Button>
                    )}
                </PageHeader>
                {!canManage && <ReadOnlyNotice />}
                <div className="grid max-w-[960px] gap-4">
                    <div role="search" className="sm:max-w-80">
                        <SearchField
                            label="Buscar documento"
                            value={text}
                            onChange={type}
                        />
                    </div>
                    {requirements.data.length === 0 ? (
                        <EmptyState
                            icon={FileSearch}
                            title="Ningún documento coincide"
                            action={<ClearFiltersAction />}
                        >
                            Prueba con otro nombre.
                        </EmptyState>
                    ) : (
                        <RequirementTable
                            requirements={requirements}
                            canManage={canManage}
                        />
                    )}
                </div>
            </div>
            {canManage && (
                <RequirementDialog
                    key={String(adding)}
                    requirement={null}
                    open={adding}
                    onOpenChange={setAdding}
                />
            )}
        </>
    );
}
