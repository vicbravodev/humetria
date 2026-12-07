import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

/**
 * The person's signature, stuck to the foot of the screen while it is pending: a document of theirs (the policy, the risks of
 * Ley Silla) is signed with a stroke and their key (spec «Firma por documento» §7). Without a key they may still confirm
 * without a signature, and are invited to sign.
 */
export default function PortalSignLink({
    signUrl,
    primary,
}: {
    signUrl: string;
    /** With a key the signature is the action; without one, the invitation under the confirmation without a signature. */
    primary: boolean;
}) {
    if (!primary) {
        return (
            <p className="text-center text-muted-foreground">
                Queda como confirmación sin firma.{' '}
                <Link
                    href={signUrl}
                    className="font-medium text-primary underline"
                >
                    Firmar con mi llave
                </Link>
            </p>
        );
    }

    return (
        <div className="flex flex-col gap-2.5">
            <Button asChild className="h-14 w-full text-lead">
                <Link href={signUrl}>Leer y firmar</Link>
            </Button>
            <p className="text-center text-muted-foreground">
                Va a trazar su firma y confirmarla con su llave.
            </p>
        </div>
    );
}
