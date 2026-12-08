import { ChevronRight, MapPin } from 'lucide-react';

/**
 * Why the page asks for the position, before it does (criterio 3.4), as a small link that opens to read, under what Marcar is
 * for. The browser asks at every tap, before the signature says who marks: the server keeps it only for people who work at a
 * center and drops it for the rest.
 */
export default function LocationNote() {
    return (
        <details className="group">
            <summary className="flex min-h-11 cursor-pointer list-none items-center gap-2 rounded-md text-base font-medium text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring [&::-webkit-details-marker]:hidden">
                <MapPin aria-hidden className="size-4 shrink-0" />
                Sobre su ubicación
                <ChevronRight
                    aria-hidden
                    className="size-4 shrink-0 transition-transform duration-base ease-out group-open:rotate-90 motion-reduce:transition-none"
                />
            </summary>
            <p className="pt-1 text-base text-muted-foreground">
                Al marcar, el teléfono le pedirá su ubicación: si usted trabaja
                en un centro, la usamos para comprobar que está ahí; si no, se
                descarta. No se guarda en este teléfono ni se sigue entre
                marcas.
            </p>
        </details>
    );
}
