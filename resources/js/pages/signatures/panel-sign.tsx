import { Head, setLayoutProps } from '@inertiajs/react';
import PanelSignScreen from '@/components/signatures/panel-sign-screen';
import type { PanelSignProps } from '@/types';

/** A document an account signs in the panel with its passkey (spec §5 and §7). */
export default function PanelSign(props: PanelSignProps) {
    setLayoutProps({ breadcrumbs: [{ title: 'Firmar documento' }] });

    return (
        <>
            <Head title="Firmar documento" />
            <PanelSignScreen {...props} />
        </>
    );
}
