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
                {offer.expiresOn !== null && (
                    <p className="text-base text-muted-foreground">
                        Versión {offer.version}. Vence el {offer.expiresOn}.
                    </p>
                )}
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
            {/* Seam: Tarea 20 adds «Acepto la oferta» and «Declino la oferta» here, with the note of what is kept as proof. */}
        </section>
    );
}
