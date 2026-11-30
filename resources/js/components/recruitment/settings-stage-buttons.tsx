import { ArrowDown, ArrowUp, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';

/** Move a stage up or down, or remove it; the postulación and the contratación stay where they are. */
export default function SettingsStageButtons({
    place,
    locked,
    on,
}: {
    /** «etapa 3», for the names the buttons are read by. */
    place: string;
    locked: { up: boolean; down: boolean; remove: boolean };
    on: { move: (step: -1 | 1) => void; remove: () => void };
}) {
    return (
        <div className="flex items-center gap-1">
            <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label={`Subir ${place}`}
                disabled={locked.up}
                onClick={() => on.move(-1)}
            >
                <ArrowUp />
            </Button>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label={`Bajar ${place}`}
                disabled={locked.down}
                onClick={() => on.move(1)}
            >
                <ArrowDown />
            </Button>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label={`Quitar ${place}`}
                disabled={locked.remove}
                onClick={on.remove}
            >
                <Trash2 />
            </Button>
        </div>
    );
}
