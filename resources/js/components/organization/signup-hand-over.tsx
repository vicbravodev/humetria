import OneTimeLink from '@/components/humetria/one-time-link';
import type { ReactNode } from 'react';

type AccessLink = {
    name: string;
    url: string;
    code: string | null;
    qr: string;
    hours?: number;
};

/**
 * A request approved whose invitation reaches nobody (no email, no WhatsApp): its access link and QR, this once, for
 * RH to hand over in person, as Accesos does. The QR is Accesos' own, handed in by the page.
 */
export default function SignupHandOver({
    link,
    qr,
}: {
    link: AccessLink;
    qr: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-4">
            <OneTimeLink
                id="access-link"
                label={`Enlace de acceso de ${link.name}`}
                link={link.url}
            >
                {link.name} ya está en Empleados, pero la invitación no le llega
                sola: entrégale este enlace en persona o por un medio que solo
                use esa persona. Funciona una sola vez
                {link.hours === undefined ? '' : `, vence en ${link.hours} h`} y
                no se vuelve a mostrar.
                {link.code !== null && (
                    <>
                        {' '}
                        En la app también puede escribir el código{' '}
                        <span className="font-mono font-semibold">
                            {link.code}
                        </span>
                        .
                    </>
                )}
            </OneTimeLink>
            {qr}
        </div>
    );
}
