import { Head } from '@inertiajs/react';
import TabletScreen from '@/components/signatures/tablet-screen';
import type { TabletProps } from '@/types';

/**
 * «Documentos por firmar» on the center's tablet: no account, its screen's cookie. Nothing of anyone comes with the page; a person
 * names themselves with their badge and PIN, and the tablet forgets them when they finish or stop touching it.
 */
export default function Tablet(props: TabletProps) {
    return (
        <>
            <Head title={`Documentos por firmar · ${props.center}`} />
            <TabletScreen {...props} />
        </>
    );
}
