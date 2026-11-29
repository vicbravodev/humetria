import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

/**
 * «Modo tableta» of an open link: one company tablet where people answer one after another. Its page comes with the
 * tablet mode itself (Task 13); until then the button stays disabled and says so, with no address to fail.
 */
export default function TabletCard({ kioskUrl }: { kioskUrl: string | null }) {
    return (
        <section
            className="flex flex-col gap-3 card p-5"
            aria-labelledby="tableta"
        >
            <h2 id="tableta" className="text-lg font-semibold">
                Modo tableta
            </h2>
            <p className="text-sm text-muted-foreground">
                Para quien no trae celular: abre esta aplicación en una tableta
                de la empresa y cada persona contesta ahí, una tras otra. Al
                abrirlo se cierra tu sesión en ese equipo.
            </p>
            <div>
                {kioskUrl === null ? (
                    <Button variant="outline" disabled>
                        Abrir modo tableta
                    </Button>
                ) : (
                    <Button variant="outline" asChild>
                        <Link href={kioskUrl}>Abrir modo tableta</Link>
                    </Button>
                )}
            </div>
            {kioskUrl === null && (
                <p className="text-sm text-muted-foreground">
                    El modo tableta todavía no está disponible.
                </p>
            )}
        </section>
    );
}
