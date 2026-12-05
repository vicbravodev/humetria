import { Link } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import PortalSignLink from '@/components/humetria/portal-sign-link';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { MyContractSheet } from '@/types';

/**
 * The acknowledgement of «4. Su contrato»: signed already, with its acta; «Leer y firmar» (spec «Firma por documento» §7:
 * read, draw the signature, confirm with the key); or, for a person without a key in use, where to create one first. It never
 * takes a confirmation without a signature (otherwise their file could never complete without a key).
 */
export default function PortalContractSign({
    sheet,
}: {
    sheet: MyContractSheet;
}) {
    if (sheet.acknowledged) {
        return (
            <p className="flex min-h-12 flex-wrap items-center gap-2">
                <Badge variant="success">Acuse firmado</Badge>
                Ya firmó el acuse de este contrato.
                {sheet.actaUrl !== null && (
                    <a
                        href={sheet.actaUrl}
                        className="touch-hit rounded-sm font-medium whitespace-nowrap text-primary underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    >
                        Ver mi acta
                    </a>
                )}
            </p>
        );
    }

    if (!sheet.hasKey) {
        return (
            <div className="flex flex-col gap-3">
                <p>
                    Para firmar el acuse necesita su llave de acceso. Créela en
                    este teléfono; después vuelva aquí.
                </p>
                <Button asChild className="h-14 w-full text-lg font-semibold">
                    <Link href={sheet.keyUrl}>
                        <KeyRound aria-hidden="true" />
                        Crear mi llave
                    </Link>
                </Button>
            </div>
        );
    }

    return sheet.signUrl === null ? null : (
        <PortalSignLink signUrl={sheet.signUrl} primary />
    );
}
