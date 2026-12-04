import { Button } from '@/components/ui/button';

/**
 * Under the steps of the QR, on a screen RH allowed to take marks with a badge and a PIN (criterio 4.2; board «Pantalla del
 * QR»): the way in for whoever has no phone, or whose phone does not work.
 */
export default function KioskNoPhone({ onStart }: { onStart: () => void }) {
    return (
        <div className="flex flex-col items-start gap-2 border-t pt-5">
            <p className="text-lg text-muted-foreground">
                ¿No tiene teléfono o no le funciona?
            </p>
            <Button
                variant="outline"
                size="lg"
                className="h-12 text-lead"
                onClick={onStart}
            >
                No tengo teléfono: marcar aquí
            </Button>
        </div>
    );
}
