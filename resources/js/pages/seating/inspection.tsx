import { Head, setLayoutProps } from '@inertiajs/react';
import InspectionDossier from '@/components/humetria/inspection-dossier';
import InspectionItem from '@/components/humetria/inspection-item';
import InspectionList from '@/components/humetria/inspection-list';
import PageHeader from '@/components/humetria/page-header';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { seatingCrumbs } from '@/lib/seating/crumbs';
import type { InspectionItem as Item } from '@/types';

/** Board V3-Inspeccion for Ley Silla: what an inspector would ask for today in a center, what is missing first, and its dossier. */
export default function SeatingInspection({
    workCenter,
    applicable,
    missing,
    ready,
    dossierHref,
    notApplicable,
}: {
    workCenter: { id: string; name: string };
    applicable: number;
    missing: Item[];
    ready: Item[];
    dossierHref: string | null;
    /** Which requirements do not apply and why, one sentence per reason (criterio C-03). */
    notApplicable: string[];
}) {
    const tenantSlug = useTenantSlug();
    // What has nothing registered is «Sin registros», the word of the board of the center, and not «Te falta».
    const lacking = missing.filter((item) => item.state !== 'pending');
    const unregistered = missing.filter((item) => item.state === 'pending');
    setLayoutProps({
        breadcrumbs: seatingCrumbs(tenantSlug, workCenter, {
            title: 'Inspección',
        }),
    });

    return (
        <>
            <Head title={`Inspección Ley Silla · ${workCenter.name}`} />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    title={`Si hoy llegara una inspección a ${workCenter.name}`}
                    description="Esto es lo que te pediría el inspector de la Ley Silla, en palabras llanas. Lo que tienes está listo en el expediente; lo que falta tiene su botón para resolverlo."
                />
                <div className="grid gap-8 wide:grid-cols-[minmax(0,1fr)_360px]">
                    <div className="flex min-w-0 flex-col gap-6">
                        <InspectionList
                            id="missing"
                            title="Te falta"
                            count={lacking.length}
                            applicable={applicable}
                            empty="No te falta nada por resolver."
                        >
                            {lacking.map((item, index) => (
                                <InspectionItem
                                    key={item.numeral}
                                    item={item}
                                    primary={index === 0}
                                />
                            ))}
                        </InspectionList>
                        {unregistered.length > 0 && (
                            <InspectionList
                                id="unregistered"
                                title="Sin registros"
                                count={unregistered.length}
                                applicable={applicable}
                                empty=""
                            >
                                {unregistered.map((item) => (
                                    <InspectionItem
                                        key={item.numeral}
                                        item={item}
                                        primary={false}
                                    />
                                ))}
                            </InspectionList>
                        )}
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
                        {notApplicable.map((sentence) => (
                            <p
                                key={sentence}
                                className="text-sm text-muted-foreground"
                            >
                                {sentence}
                            </p>
                        ))}
                    </div>
                    {dossierHref !== null && (
                        <InspectionDossier href={dossierHref} />
                    )}
                </div>
            </div>
        </>
    );
}
