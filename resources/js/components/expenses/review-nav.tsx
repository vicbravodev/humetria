import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { pesosWithCode } from '@/lib/expenses/pesos';
import type { ReviewExpenseLine } from '@/types';

/** Over the receipt open: which of how many it is, its category and amount, and the ones before and after it. */
export default function ReviewNav({
    line,
    position,
    onSelect,
}: {
    line: ReviewExpenseLine;
    position: {
        index: number;
        total: number;
        previous: string | null;
        next: string | null;
    };
    onSelect: (id: string) => void;
}) {
    const go = (id: string | null) => () => {
        if (id !== null) {
            onSelect(id);
        }
    };

    return (
        <div className="flex items-center justify-between gap-3 border-b p-6">
            <div className="flex min-w-0 flex-col gap-0.5">
                <span className="text-caption text-muted-foreground uppercase">
                    Comprobante {position.index + 1} de {position.total}
                </span>
                <span className="text-lg font-semibold">
                    {line.category} ·{' '}
                    <span className="whitespace-nowrap">
                        {pesosWithCode(line.amount)}
                    </span>
                </span>
            </div>
            <div className="flex shrink-0 gap-1.5">
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    aria-label="Comprobante anterior"
                    disabled={position.previous === null}
                    onClick={go(position.previous)}
                >
                    <ChevronLeft aria-hidden />
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    aria-label="Comprobante siguiente"
                    disabled={position.next === null}
                    onClick={go(position.next)}
                >
                    <ChevronRight aria-hidden />
                </Button>
            </div>
        </div>
    );
}
