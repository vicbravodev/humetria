import { Badge } from '@/components/ui/badge';
import { internalCapNote } from '@/lib/attendance/overview';

/**
 * «Pasó tu tope de 6 h» (criterio 2.3): the company's own weekly cap of overtime only tells, so it is an outline pill and
 * never the color of a legal limit. Nothing under it or with no cap.
 */
export default function InternalCapBadge({ hours }: { hours: number | null }) {
    const note = internalCapNote(hours);

    return note === null ? null : (
        <Badge
            variant="outline"
            title="Tu tope interno solo avisa: no bloquea marcas ni cambia los avisos legales ni el pago."
        >
            {note}
        </Badge>
    );
}
