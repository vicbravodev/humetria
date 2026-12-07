import { Link } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import IconTile from '@/components/humetria/icon-tile';
import { Button } from '@/components/ui/button';

/** An account without a passkey cannot sign: a password is not a signature. Where to create one, and nothing else. */
export default function AccountKeyNeeded({
    securityUrl,
}: {
    securityUrl: string;
}) {
    return (
        <section className="flex flex-col items-start gap-3 card p-4 md:p-6">
            <IconTile icon={KeyRound} />
            <h2 className="text-h3">Crea tu llave en Seguridad</h2>
            <p className="text-muted-foreground">
                Para firmar necesitas una llave de acceso: tu huella, tu rostro
                o el PIN de este dispositivo. La contraseña no basta. Créala y
                vuelve a esta página.
            </p>
            <Button asChild className="h-11">
                <Link href={securityUrl}>Ir a Seguridad</Link>
            </Button>
        </section>
    );
}
