import { Badge } from '@/components/ui/badge';
import type { PortalExpenseLine } from '@/types';

/** What accounting said of what was spent: accepted, or rejected; nothing of an estimate or before it was reviewed. */
export default function LineVerdict({ line }: { line: PortalExpenseLine }) {
    if (line.phase !== 'actual' || line.status === 'pending') {
        return null;
    }

    return line.status === 'accepted' ? (
        <Badge variant="success">Aceptado</Badge>
    ) : (
        <Badge variant="destructive">Rechazado</Badge>
    );
}
