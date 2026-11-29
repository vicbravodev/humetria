import { Form, Link } from '@inertiajs/react';
import Notice from '@/components/humetria/notice';
import OfferVersions from '@/components/recruitment/offer-versions';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { approve, letter, send } from '@/routes/tenant/recruitment/offers';
import { show as candidate } from '@/routes/tenant/recruitment/candidates';
import type { SelectedOffer } from '@/types';

/**
 * «Oferta seleccionada»: who and for what, why it waits for approval (and the button, for whoever may approve), the button to
 * send it once approved, and every version of the offer of that application, the newest first.
 */
export default function OfferSelected({
    offer,
    canManage,
    canApprove,
}: {
    offer: SelectedOffer;
    canManage: boolean;
    canApprove: boolean;
}) {
    const tenant = useTenantSlug();

    return (
        <section
            aria-labelledby="selected-offer"
            className="flex min-w-0 flex-[999_1_560px] flex-col gap-6 rounded-[14px] border bg-card p-6"
        >
            <div className="flex flex-col gap-1">
                <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                    Oferta seleccionada
                </p>
                <h2 id="selected-offer" className="text-xl font-semibold">
                    <Link
                        href={candidate.url(
                            { tenant, candidate: offer.candidateId },
                            { query: { application: offer.applicationId } },
                        )}
                        className="hover:underline"
                    >
                        {offer.candidate}
                    </Link>{' '}
                    · {offer.vacancy}
                </h2>
                {offer.onboardingUrl !== null && (
                    <Link
                        href={offer.onboardingUrl}
                        className="self-start font-medium text-primary hover:underline"
                    >
                        Ver expediente de ingreso
                    </Link>
                )}
            </div>
            {offer.approvalReason !== null && (
                <Notice
                    action={
                        canApprove ? (
                            <Form
                                {...approve.form({ tenant, offer: offer.id })}
                            >
                                {({ processing }) => (
                                    <Button
                                        size="sm"
                                        type="submit"
                                        disabled={processing}
                                    >
                                        Aprobar oferta
                                    </Button>
                                )}
                            </Form>
                        ) : undefined
                    }
                >
                    <strong>{offer.approvalReason}</strong> La aprueba alguien
                    con el permiso «Aprobar ofertas».
                </Notice>
            )}
            {canManage && offer.status === 'approved' && (
                <Form
                    {...send.form({ tenant, offer: offer.id })}
                    className="flex flex-wrap items-center gap-3"
                >
                    {({ processing, errors }) => (
                        <>
                            <Button type="submit" disabled={processing}>
                                Enviar oferta
                            </Button>
                            <span className="text-sm text-muted-foreground">
                                {errors['offer'] ??
                                    'Le llega por correo con su enlace personal para responderla.'}
                            </span>
                        </>
                    )}
                </Form>
            )}
            <OfferVersions versions={offer.versions} />
            {offer.hasLetter && (
                <Button asChild variant="outline" className="self-start">
                    <a href={letter.url({ tenant, offer: offer.id })}>
                        Descargar la carta firmada
                    </a>
                </Button>
            )}
            <p className="text-sm text-muted-foreground">
                Una versión nueva reemplaza a la anterior: el enlace de la
                persona ya no deja aceptar la vieja.
            </p>
        </section>
    );
}
