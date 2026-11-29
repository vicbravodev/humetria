import { Head } from '@inertiajs/react';
import LinkUnavailable from '@/components/link-unavailable';
import PublicFrame from '@/components/public-frame';

/**
 * The page of a link that does not open, for any reason (pantalla Enlace-Vencido): it names no company and no cause, so a
 * stranger learns nothing but that it does not work.
 */
export default function PublicInactive() {
    return (
        <PublicFrame centered>
            <Head title="Enlace no disponible" />
            <LinkUnavailable>
                Pídale a Recursos Humanos de su empresa el enlace vigente.
            </LinkUnavailable>
        </PublicFrame>
    );
}
