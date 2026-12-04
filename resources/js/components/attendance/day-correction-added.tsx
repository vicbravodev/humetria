import CorrectionTypeField from '@/components/attendance/correction-type-field';
import { Button } from '@/components/ui/button';
import type { SheetRow } from '@/lib/attendance/day-correction';

/** Which mark is missing, with the way to take the row back. */
export default function DayCorrectionAdded({
    row,
    onChange,
    onRemove,
}: {
    row: SheetRow;
    onChange: (change: Partial<SheetRow>) => void;
    onRemove: () => void;
}) {
    return (
        <>
            <CorrectionTypeField
                name={`mark-type-${row.key}`}
                value={row.type}
                onChange={(type) => onChange({ type })}
            />
            <div className="flex items-center justify-between gap-3">
                <span className="text-base text-muted-foreground">
                    Falta: agregada por usted
                </span>
                <Button
                    type="button"
                    variant="ghost"
                    className="min-h-11 text-base"
                    onClick={onRemove}
                >
                    Quitar
                </Button>
            </div>
        </>
    );
}
