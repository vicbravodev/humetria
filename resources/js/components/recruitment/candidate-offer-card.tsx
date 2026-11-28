import CandidateOfferAnswer from '@/components/recruitment/candidate-offer-answer';
import type { CandidateOffer } from '@/types';

/** The offer in force of an application, as its candidate reads it (board estado-candidato, «Su oferta»). */
export default function CandidateOfferCard({
    id,
    offer,
}: {
    /** The application's: one page may show an offer per application. */
    id: string;
    offer: CandidateOffer;
}) {
    return (
        <section
            aria-labelledby={`offer-${id}`}
            className="flex flex-col gap-4 rounded-[14px] border bg-card p-6"
        >
            <div className="flex flex-col gap-1">
                <h2 id={`offer-${id}`} className="text-2xl font-semibold">
                    Su oferta
                </h2>
                <p className="text-base text-muted-foreground">
                    {offerLine(offer)}
                </p>
            </div>
            <dl className="flex flex-col">
                {offer.terms.map((term) => (
                    <div
                        key={term.label}
                        className="flex flex-wrap justify-between gap-x-4 gap-y-1 border-t py-3"
                    >
                        <dt className="text-muted-foreground">{term.label}</dt>
                        <dd className="font-medium tabular-nums">
                            {term.value}
                        </dd>
                    </div>
                ))}
            </dl>
            <CandidateOfferAnswer offer={offer} />
        </section>
    );
}

/** «Versión 2, del 25 de noviembre de 2026. Vence el 30 de noviembre de 2026 a las 23:59.» */
function offerLine(offer: CandidateOffer): string {
    const sent =
        offer.sentOn === null
            ? `Versión ${offer.version}.`
            : `Versión ${offer.version}, del ${offer.sentOn}.`;

    if (offer.expiresAt === null || offer.state !== 'open') {
        return sent;
    }

    return `${sent} Vence el ${offer.expiresAt}.`;
}
