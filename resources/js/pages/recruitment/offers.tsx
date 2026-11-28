import { Head, setLayoutProps } from '@inertiajs/react';
import { useState } from 'react';
import PageHeader from '@/components/humetria/page-header';
import Pagination from '@/components/humetria/pagination';
import OfferEmpty from '@/components/recruitment/offer-empty';
import OfferRecord from '@/components/recruitment/offer-record';
import OfferSelected from '@/components/recruitment/offer-selected';
import OfferTable from '@/components/recruitment/offer-table';
import OfferTermsSheet from '@/components/recruitment/offer-terms-sheet';
import OfferToolbar from '@/components/recruitment/offer-toolbar';
import { Badge } from '@/components/ui/badge';
import { recruitmentTrail } from '@/lib/recruitment/trail';
import type { OfferRow, OfferTab, Paginated, SelectedOffer } from '@/types';

/**
 * The offers of the company (board Ofertas), by tab, the newest first, paged on the server; the one in focus with its
 * versions, its approval and, once sent, the manual record of the answer with the signed letter.
 */
export default function RecruitmentOffers({
    tab,
    counts,
    filters,
    offers,
    selected,
    today,
    seesOffers,
    canManage,
    canApprove,
}: {
    tab: OfferTab;
    counts: Record<OfferTab, number>;
    filters: { q: string };
    offers: Paginated<OfferRow>;
    selected: SelectedOffer | null;
    today: string;
    seesOffers: boolean;
    canManage: boolean;
    canApprove: boolean;
}) {
    const [revising, setRevising] = useState<OfferRow | null>(null);

    setLayoutProps({ breadcrumbs: recruitmentTrail('Ofertas') });

    return (
        <>
            <Head title="Ofertas" />
            <div className="flex w-full flex-col gap-6 px-4 py-6 md:gap-8 md:px-10 md:pt-8 md:pb-16">
                <PageHeader
                    title="Ofertas"
                    status={
                        counts.pending > 0 ? (
                            <Badge variant="warning">
                                {counts.pending} por aprobar
                            </Badge>
                        ) : undefined
                    }
                    description="Una oferta que sale del rango de su vacante pide aprobación. La persona la acepta o la declina en su enlace; aquí también puedes registrarla con la carta firmada."
                />
                <OfferToolbar filters={{ ...filters, tab }} counts={counts} />
                {!seesOffers ? (
                    <p className="text-sm text-muted-foreground">
                        Solo quien hace o aprueba ofertas ve a quién se le
                        ofrece y por cuánto. Aquí ves cuántas hay en cada
                        estado.
                    </p>
                ) : offers.data.length === 0 ? (
                    <OfferEmpty tab={tab} searching={filters.q !== ''} />
                ) : (
                    <OfferTable
                        offers={offers.data}
                        canManage={canManage}
                        onRevise={setRevising}
                    />
                )}
                <Pagination page={offers} label="Páginas de ofertas" />
                {selected !== null && (
                    <div className="flex flex-wrap items-start gap-6">
                        <OfferSelected
                            offer={selected}
                            canManage={canManage}
                            canApprove={canApprove}
                        />
                        {canManage && selected.status === 'sent' && (
                            <OfferRecord
                                key={selected.id}
                                offer={selected}
                                today={today}
                            />
                        )}
                    </div>
                )}
            </div>
            {revising !== null && (
                <OfferTermsSheet
                    key={revising.id}
                    target={{ offer: revising.id }}
                    terms={revising.terms}
                    today={today}
                    open
                    onOpenChange={(open) => setRevising(open ? revising : null)}
                />
            )}
        </>
    );
}
