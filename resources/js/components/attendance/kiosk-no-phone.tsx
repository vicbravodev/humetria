import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

/**
 * Under the steps of the QR, on a screen RH allowed to take marks with a badge and a PIN (criterio 4.2; board «Pantalla del
 * QR»): the way in for whoever has no phone, or whose phone does not work, and to the documents a person signs on this
 * tablet with the same badge and PIN.
 */
export default function KioskNoPhone({
    onStart,
    signUrl,
}: {
    onStart: () => void;
    /** «Documentos por firmar» on this screen (Firmas). */
    signUrl: string;
}) {
    return (
        <div className="flex flex-col items-start gap-2 border-t pt-5">
            <p className="text-lg text-muted-foreground">
                ¿No tiene teléfono o no le funciona?
            </p>
            {/* Side by side: the code keeps the whole height of a laptop's screen. */}
            <div className="flex flex-wrap gap-3">
                <Button
                    variant="outline"
                    size="lg"
                    className="h-12 text-lead"
                    onClick={onStart}
                >
                    No tengo teléfono: marcar aquí
                </Button>
                <Button
                    asChild
                    variant="ghost"
                    size="lg"
                    className="h-12 text-lead text-primary"
                >
                    <Link href={signUrl}>Documentos por firmar</Link>
                </Button>
            </div>
        </div>
    );
}
