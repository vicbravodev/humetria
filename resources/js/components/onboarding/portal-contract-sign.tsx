import { Link } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useContractAcknowledgement } from '@/hooks/use-contract-acknowledgement';
import { proofKeyMessage } from '@/lib/worker-access/proof';
import type { MyContractSheet } from '@/types';

/**
 * The acknowledgement of «4. Su contrato»: signed already, the button to sign it with the key, or, for a person without a
 * key in use, where to create one first (otherwise their file could never complete).
 */
export default function PortalContractSign({
    sheet,
}: {
    sheet: MyContractSheet;
}) {
    const { working, failure, sign } = useContractAcknowledgement(sheet);

    if (sheet.acknowledged) {
        return (
            <p className="flex min-h-12 flex-wrap items-center gap-2">
                <Badge variant="success">Acuse firmado</Badge>
                Ya firmó el acuse de este contrato.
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

    return (
        <>
            <Button
                className="h-14 w-full text-lg font-semibold"
                disabled={working}
                onClick={() => void sign()}
            >
                <KeyRound aria-hidden="true" />
                Firmar acuse con mi llave
            </Button>
            {failure !== null && (
                <p role="alert" className="text-destructive">
                    {proofKeyMessage(failure)}
                </p>
            )}
        </>
    );
}
