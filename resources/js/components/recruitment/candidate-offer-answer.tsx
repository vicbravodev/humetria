import { router } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';
import type { CandidateOffer } from '@/types';

const DONE = {
    accepted: 'Aceptó esta oferta',
    declined: 'Declinó esta oferta',
} as const;

/**
 * «Acepto la oferta» and «Declino la oferta», each confirmed (a tap on a phone is easy to miss), with what is kept as proof;
 * once answered or expired, where it stands instead.
 */
export default function CandidateOfferAnswer({
    offer,
}: {
    offer: CandidateOffer;
}) {
    // One answer at a time: a double tap sends one.
    const [sending, setSending] = useState(false);
    const { acceptUrl, declineUrl } = offer;
    const send = (url: string) =>
        router.post(
            url,
            {},
            {
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
            },
        );

    if (offer.state === 'accepted' || offer.state === 'declined') {
        return (
            <p role="status" className="font-medium">
                {DONE[offer.state]}
                {offer.answeredOn === null ? '.' : ` el ${offer.answeredOn}.`}
                {offer.state === 'accepted' &&
                    ' La empresa le escribirá con los siguientes pasos.'}
            </p>
        );
    }

    if (acceptUrl === null || declineUrl === null) {
        return (
            <p role="status" className="text-base text-muted-foreground">
                Esta oferta venció. Si aún le interesa, escríbale a la empresa.
            </p>
        );
    }

    return (
        <>
            <div className="flex flex-col gap-2.5">
                <ConfirmDialog
                    trigger={
                        <Button
                            className="h-14 w-full text-lg font-semibold"
                            disabled={sending}
                        >
                            Acepto la oferta
                        </Button>
                    }
                    title="¿Acepta la oferta?"
                    description="Guardamos su respuesta con la fecha, la hora y esta versión de la oferta."
                    confirmLabel="Acepto la oferta"
                    dismissLabel="Volver"
                    destructive={false}
                    onConfirm={() => send(acceptUrl)}
                />
                <ConfirmDialog
                    trigger={
                        <Button
                            variant="outline"
                            className="h-14 w-full text-lg"
                            disabled={sending}
                        >
                            Declino la oferta
                        </Button>
                    }
                    title="¿Declina la oferta?"
                    description="No necesita darnos un motivo. La empresa ya no le tomará en cuenta para esta oferta."
                    confirmLabel="Declino la oferta"
                    dismissLabel="Volver"
                    onConfirm={() => send(declineUrl)}
                />
            </div>
            <p className="text-base text-muted-foreground">
                Al responder guardamos la fecha, la hora y esta versión de la
                oferta como constancia. Si la empresa la cambia, verá la nueva
                aquí.
            </p>
        </>
    );
}
