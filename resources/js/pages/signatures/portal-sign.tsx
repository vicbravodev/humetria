import { Head } from '@inertiajs/react';
import PortalSignScreen from '@/components/signatures/portal-sign-screen';
import type { PortalSignProps } from '@/types';

/** A document the person signs in their pages with their key (spec §5). */
export default function PortalSign(props: PortalSignProps) {
    return (
        <>
            <Head
                title={props.signed === null ? 'Firmar documento' : 'Firmado'}
            />
            <PortalSignScreen {...props} />
        </>
    );
}
