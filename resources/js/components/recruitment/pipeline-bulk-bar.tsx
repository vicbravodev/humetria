import BulkBar from '@/components/humetria/bulk-bar';
import { Button } from '@/components/ui/button';

/** Over the chosen cards: move them all, or reject them with a reason (only those still in process). */
export default function PipelineBulkBar({
    count,
    rejectable,
    onClear,
    onAction,
}: {
    count: number;
    rejectable: boolean;
    onClear: () => void;
    onAction: (kind: 'move' | 'reject') => void;
}) {
    if (count === 0) {
        return null;
    }

    return (
        <div className="sticky bottom-(--tab-bar-clearance) z-10 overflow-hidden rounded-[14px] border bg-card shadow-raised md:bottom-4">
            <BulkBar
                count={count}
                one="postulación elegida"
                many="postulaciones elegidas"
                onClear={onClear}
            >
                <Button onClick={() => onAction('move')}>Mover a…</Button>
                {rejectable && (
                    <Button
                        variant="outline"
                        onClick={() => onAction('reject')}
                    >
                        Rechazar con motivo
                    </Button>
                )}
            </BulkBar>
        </div>
    );
}
