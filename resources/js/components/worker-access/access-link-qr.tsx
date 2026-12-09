/**
 * The QR of the link RH hands over, beside it: the person reads it with «Escanear invitación» of the app (or with the
 * phone's camera, which opens the link) right there, without typing anything. Shown this once, like the link.
 */
export default function AccessLinkQr({
    qr,
    name,
}: {
    qr: string;
    name: string;
}) {
    return (
        <figure className="flex flex-col items-center gap-2 rounded-lg border bg-accent p-4 text-center sm:flex-row sm:text-left">
            <img
                src={qr}
                alt={`Código QR del enlace de acceso de ${name}`}
                className="size-40 shrink-0 rounded-md bg-white"
            />
            <figcaption className="text-sm text-pretty text-muted-foreground">
                Si {name} está contigo, que abra la app de Humetría en su
                teléfono, toque «Escanear invitación» y apunte a este código.
                Sin la app, la cámara del teléfono abre el enlace.
            </figcaption>
        </figure>
    );
}
