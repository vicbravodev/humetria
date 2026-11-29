import { Head, setLayoutProps } from '@inertiajs/react';
import InspectionDossier from '@/components/humetria/inspection-dossier';
import InspectionItem from '@/components/humetria/inspection-item';
import InspectionList from '@/components/humetria/inspection-list';
import PageHeader from '@/components/humetria/page-header';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { dashboard } from '@/routes/tenant';
import { route } from '@/routes/tenant/telework';
import type { InspectionItem as Item } from '@/types';

/** Board V3-Inspeccion: what an inspector would ask for today in a center, what is missing first, and its dossier. */
export default function TeleworkInspection({
    workCenter,
    applicable,
    missing,
    ready,
    dossierHref,
}: {
    workCenter: { id: string; name: string };
    applicable: number;
    missing: Item[];
    ready: Item[];
    dossierHref: string | null;
}) {
    const tenantSlug = useTenantSlug();
    setLayoutProps({
        breadcrumbs: [
            { title: 'Panel', href: dashboard(tenantSlug) },
            {
                title: workCenter.name,
                href: route([tenantSlug, workCenter.id]),
            },
            { title: 'Inspección' },
        ],
    });

    return (
        <>
            <Head title={`Inspección NOM-037 · ${workCenter.name}`} />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    title={`Si hoy llegara una inspección a ${workCenter.name}`}
                    description="Esto es lo que te pediría el inspector, en sus palabras y en las tuyas. Lo que tienes está listo en el expediente; lo que falta tiene su botón para resolverlo."
                />
                <div className="grid gap-8 min-[1240px]:grid-cols-[minmax(0,1fr)_360px]">
                    <div className="flex min-w-0 flex-col gap-6">
                        <InspectionList
                            id="missing"
                            title="Te falta"
                            count={missing.length}
                            applicable={applicable}
                            empty="No te falta nada: puedes mostrar cada renglón."
                        >
                            {missing.map((item, index) => (
                                <InspectionItem
                                    key={item.numeral}
                                    item={item}
                                    primary={index === 0}
                                />
                            ))}
                        </InspectionList>
                        <InspectionList
                            id="ready"
                            title="Lo puedes mostrar"
                            count={ready.length}
                            applicable={applicable}
                            empty="Todavía no tienes nada que mostrar. Empieza por lo que te falta."
                        >
                            {ready.map((item) => (
                                <InspectionItem
                                    key={item.numeral}
                                    item={item}
                                    primary={false}
                                />
                            ))}
                        </InspectionList>
                    </div>
                    {dossierHref !== null && (
                        <InspectionDossier href={dossierHref} />
                    )}
                </div>
            </div>
        </>
    );
}
