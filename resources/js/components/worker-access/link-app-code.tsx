/**
 * «¿Usa la app de Humetría?»: the short code of the invitation, to type in the app instead of «Continuar», and, from `md` up
 * (a computer: a phone cannot read its own screen), the same code as a QR for the app's «Escanear invitación».
 */
export default function LinkAppCode({
    appCode,
    appQr,
}: {
    appCode: string;
    /** The code as a QR (an SVG data URI); null when there is none. */
    appQr: string | null;
}) {
    return (
        <div className="flex flex-col items-center gap-1 card p-6 text-center">
            <span className="text-base font-semibold">
                ¿Usa la app de Humetría?
            </span>
            <span className="text-base text-muted-foreground">
                En lugar de «Continuar», escriba este código en la app:
            </span>
            <span className="font-mono text-title-portal select-all">
                {appCode}
            </span>
            {appQr !== null && (
                <div className="mt-4 hidden flex-col items-center gap-2 md:flex">
                    <img
                        src={appQr}
                        alt={`Código QR de su invitación: ${appCode}`}
                        className="size-48 rounded-md bg-white"
                    />
                    <span className="text-base text-pretty text-muted-foreground">
                        ¿La abrió en la computadora? En la app, toque «Escanear
                        invitación» y apunte a este código.
                    </span>
                </div>
            )}
        </div>
    );
}
