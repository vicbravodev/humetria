import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';

/**
 * «Modo tableta» of an open link that takes answers (board AplicacionTableta): one company tablet where people answer one
 * after another. It asks first, because opening it signs this person out of the panel on this device. Without `kioskUrl` (a
 * session that came in by single sign-on, `needsPassword`) it says why it stays shut instead; with neither, nothing.
 */
export default function TabletCard({
    kioskUrl,
    needsPassword,
    applicationName,
}: {
    kioskUrl: string | null;
    needsPassword: boolean;
    applicationName: string;
}) {
    if (kioskUrl === null && !needsPassword) {
        return null;
    }

    return (
        <section
            className="flex flex-col gap-3 card p-5"
            aria-labelledby="tableta"
        >
            <h2 id="tableta" className="text-card-title">
                Modo tableta
            </h2>
            <p className="text-sm text-muted-foreground">
                Para quien no trae celular: abre esta aplicación en una tableta
                de la empresa y cada persona contesta ahí, una tras otra. Al
                abrirlo se cierra tu sesión en ese equipo.
            </p>
            {kioskUrl === null ? (
                <p className="text-sm">
                    El modo tableta se inicia desde una sesión con contraseña:
                    quien entra con el proveedor de tu empresa podría volver a
                    entrar sin escribirla.
                </p>
            ) : (
                <div>
                    <ConfirmDialog
                        trigger={
                            <Button variant="outline">
                                Abrir modo tableta
                            </Button>
                        }
                        title="¿Abrir el modo tableta en este equipo?"
                        description={`Se cierra tu sesión aquí y la tableta queda lista para contestar «${applicationName}» hasta que la aplicación cierre. Para volver al panel tendrás que iniciar sesión otra vez.`}
                        confirmLabel="Abrir modo tableta"
                        destructive={false}
                        form={{ action: kioskUrl, method: 'post' }}
                    >
                        <ul className="flex list-disc flex-col gap-2 pl-5 text-sm text-muted-foreground">
                            <li>
                                Úsalo en una tableta de la empresa, no en tu
                                computadora.
                            </li>
                            <li>
                                Entre una persona y otra no queda nada en la
                                pantalla ni en el navegador.
                            </li>
                            <li>
                                Si extiendes el cierre, la tableta sigue
                                funcionando sin tocarla.
                            </li>
                        </ul>
                    </ConfirmDialog>
                </div>
            )}
        </section>
    );
}
