import type { SignFailure } from '@/lib/signatures/sign-document';
import { SERVER_TROUBLE } from '@/lib/worker-access/http';

/** How a page speaks: the portal and the tablet treat the person as «usted», the panel says «tú». */
export type Voice = 'usted' | 'tu';

const USTED: Record<SignFailure, string> = {
    cancelled: 'No se confirmó su llave. Vuelva a intentarlo.',
    refused: 'No pudimos comprobar su llave. Intente de nuevo.',
    changed:
        'El documento cambió mientras lo firmaba. Léalo de nuevo antes de firmar.',
    no_key: 'Para firmar necesita su llave de acceso.',
    invalid: 'No se pudo leer el trazo. Bórrelo y vuelva a trazar.',
    unsupported: 'Este navegador no puede usar llaves de acceso.',
    server: SERVER_TROUBLE,
    failed: 'No hay conexión con el servidor. Revise su señal e intente de nuevo.',
};

const TU: Record<SignFailure, string> = {
    cancelled: 'No se confirmó tu llave. Vuelve a intentarlo.',
    refused: 'No pudimos comprobar tu llave. Intenta de nuevo.',
    changed:
        'El documento cambió mientras lo firmabas. Léelo de nuevo antes de firmar.',
    no_key: 'Para firmar necesitas una llave de acceso. Créala en Seguridad.',
    invalid: 'No se pudo leer el trazo. Bórralo y vuelve a trazar.',
    unsupported: 'Este navegador no puede usar llaves de acceso.',
    server: 'Algo salió mal de nuestro lado. Vuelve a intentarlo en unos minutos.',
    failed: 'No hay conexión con el servidor. Revisa tu conexión e intenta de nuevo.',
};

/** What to say when a signature did not end in an acta: what happened and what to do next. */
export function signMessage(failure: SignFailure, voice: Voice): string {
    return (voice === 'usted' ? USTED : TU)[failure];
}
