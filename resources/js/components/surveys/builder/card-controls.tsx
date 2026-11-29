import { ChevronDown, ChevronUp, Copy, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';

/**
 * Up, down and, when given, duplicate and take away: the buttons of a card of the builder, named after what they move.
 * The first card does not go up, nor the last one down.
 */
export default function CardControls({
    name,
    edges,
    onMove,
    onDuplicate,
    onRemove,
}: {
    /** «la pregunta 3», «la sección 2». */
    name: string;
    edges: { first: boolean; last: boolean };
    onMove: (step: -1 | 1) => void;
    onDuplicate?: () => void;
    onRemove?: () => void;
}) {
    return (
        <div className="flex items-center gap-1">
            <Button
                variant="ghost"
                size="icon"
                aria-label={`Subir ${name}`}
                disabled={edges.first}
                onClick={() => onMove(-1)}
            >
                <ChevronUp aria-hidden />
            </Button>
            <Button
                variant="ghost"
                size="icon"
                aria-label={`Bajar ${name}`}
                disabled={edges.last}
                onClick={() => onMove(1)}
            >
                <ChevronDown aria-hidden />
            </Button>
            {onDuplicate !== undefined && (
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label={`Duplicar ${name}`}
                    onClick={onDuplicate}
                >
                    <Copy aria-hidden />
                </Button>
            )}
            {onRemove !== undefined && (
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label={`Quitar ${name}`}
                    onClick={onRemove}
                >
                    <Trash2 aria-hidden />
                </Button>
            )}
        </div>
    );
}
