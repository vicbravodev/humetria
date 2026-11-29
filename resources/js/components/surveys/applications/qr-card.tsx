import { Check, Copy, Download } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';

/** «Enlace y QR» of an open link: to project it, print it or send it. It stops working when the application closes. */
export default function QrCard({
    name,
    qrUrl,
    openUrl,
}: {
    name: string;
    qrUrl: string;
    openUrl: string;
}) {
    const [copied, copy] = useClipboard();

    return (
        <section className="flex flex-col gap-4 card p-5" aria-labelledby="qr">
            <h2 id="qr" className="text-lg font-semibold">
                Enlace y QR
            </h2>
            <img
                src={qrUrl}
                alt={`Código QR de ${name}`}
                className="size-[200px] self-center rounded-xl border-2 border-foreground p-2"
            />
            <p className="font-mono text-sm break-all">{openUrl}</p>
            <div className="flex flex-wrap gap-2">
                <Button variant="outline" size="sm" asChild>
                    <a href={qrUrl} download={`qr-${name}.svg`}>
                        <Download aria-hidden />
                        Descargar QR para imprimir
                    </a>
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => void copy(openUrl)}
                >
                    {copied === openUrl ? (
                        <Check aria-hidden />
                    ) : (
                        <Copy aria-hidden />
                    )}
                    {copied === openUrl ? 'Enlace copiado' : 'Copiar enlace'}
                </Button>
            </div>
            <p className="text-sm text-muted-foreground">
                Proyéctalo al terminar el curso. Deja de servir cuando la
                aplicación cierra.
            </p>
        </section>
    );
}
