import { Link } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import IconTile from '@/components/humetria/icon-tile';
import { Button } from '@/components/ui/button';

/**
 * A person without a key in use cannot sign: the way to create one and, when the module allows reading without signing (a
 * policy, never a contract), that confirmation instead.
 */
export default function WorkerKeyNeeded({
    keyUrl,
    unsignedUrl,
}: {
    keyUrl: string;
    unsignedUrl: string | null;
}) {
    return (
        <section className="flex flex-col items-start gap-3 card p-4 md:p-6">
            <IconTile icon={KeyRound} />
            <h2 className="text-h3">Para firmar necesita su llave</h2>
            <p className="text-muted-foreground">
                Su llave es su huella, su rostro o el PIN de este dispositivo.
                Créela una vez y vuelva a esta página para firmar.
            </p>
            <Button asChild className="h-12 w-full text-base font-semibold">
                <Link href={keyUrl}>Crear mi llave</Link>
            </Button>
            {unsignedUrl !== null && (
                <Button
                    asChild
                    variant="outline"
                    className="h-12 w-full text-base"
                >
                    <Link href={unsignedUrl}>Confirmación sin firma</Link>
                </Button>
            )}
        </section>
    );
}
