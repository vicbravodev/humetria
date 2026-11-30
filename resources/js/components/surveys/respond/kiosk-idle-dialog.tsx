import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { useKioskIdle } from '@/hooks/use-kiosk-idle';

/**
 * On a tablet, a survey left half answered asks «¿Sigue contestando?»; with no answer, it starts over for the next person.
 * Closing the question any way counts as going on.
 */
export default function KioskIdleDialog({
    onDiscard,
}: {
    onDiscard: () => void;
}) {
    const { asking, keepGoing } = useKioskIdle(onDiscard);

    return (
        <Dialog open={asking} onOpenChange={(open) => !open && keepGoing()}>
            <DialogContent>
                <DialogTitle>¿Sigue contestando?</DialogTitle>
                <DialogDescription>
                    Si no, en 30 segundos se borra lo que contestó y la encuesta
                    vuelve al inicio para la siguiente persona.
                </DialogDescription>
                <DialogFooter>
                    <Button size="lg" className="h-12" onClick={keepGoing}>
                        Sí, sigo contestando
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
