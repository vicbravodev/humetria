import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { Badge } from '@/components/ui/badge';

/**
 * A salary under the general minimum wage, as a one-line chip in its cell (the row keeps its height). The whole reason is
 * in a tooltip for the mouse and the keyboard, and in the chip itself for a screen reader.
 */
export default function BelowMinimumNote({ reason }: { reason: string }) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Badge
                    variant="warning"
                    tabIndex={0}
                    data-slot="below-minimum"
                    className="mt-1"
                >
                    Bajo el salario mínimo.
                    <span className="sr-only"> {reason}</span>
                </Badge>
            </TooltipTrigger>
            <TooltipContent className="max-w-72">{reason}</TooltipContent>
        </Tooltip>
    );
}
