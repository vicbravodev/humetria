import { Badge } from '@/components/ui/badge';
import type { PortalExpenseLine } from '@/types';

/** What accounting said of a receipt: to review, accepted (whole or up to its cap) or rejected. */
export default function ReviewStatus({ line }: { line: PortalExpenseLine }) {
    if (line.status === 'pending') {
        return <Badge variant="secondary">Por revisar</Badge>;
    }

    if (line.status === 'rejected') {
        return <Badge variant="destructive">Rechazado</Badge>;
    }

    return (
        <Badge variant="success">
            {line.accepted === null ? 'Aceptado' : 'Aceptado hasta el tope'}
        </Badge>
    );
}
