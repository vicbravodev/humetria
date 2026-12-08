import { Link } from '@inertiajs/react';
import { ChevronRight, KeyRound } from 'lucide-react';

/**
 * How to mark in a browser where nobody has marked yet, as a link that opens to read: with a key here, «Identificarme»; the
 * first key comes from RH's link; with a key elsewhere, another is added from the entrance.
 */
export default function LinkDeviceNote({ enterUrl }: { enterUrl: string }) {
    return (
        <details className="group w-full">
            <summary className="mx-auto flex min-h-11 w-fit cursor-pointer list-none items-center gap-2 rounded-md text-base font-medium text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring [&::-webkit-details-marker]:hidden">
                <KeyRound aria-hidden className="size-4 shrink-0" />
                ¿Aún no tiene su llave?
                <ChevronRight
                    aria-hidden
                    className="size-4 shrink-0 transition-transform duration-base ease-out group-open:rotate-90 motion-reduce:transition-none"
                />
            </summary>
            <p className="pt-1 text-left text-base text-muted-foreground">
                Si ya creó su llave en este dispositivo, use «Identificarme». Si
                aún no tiene una, pida a Recursos Humanos su enlace para
                crearla; le llega a su correo y sirve una sola vez. Si la tiene
                en otro equipo,{' '}
                <Link
                    href={enterUrl}
                    className="font-medium text-primary underline underline-offset-4"
                >
                    entre a su portal
                </Link>{' '}
                y agregue esta.
            </p>
        </details>
    );
}
