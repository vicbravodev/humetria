import { Building2 } from 'lucide-react';
import ChosenChip from '@/components/humetria/chosen-chip';
import type { Option } from '@/lib/option-search';

/**
 * The centers a person also marks in, as chips: with «Quitar» and the field each one sends when `onRemove` is given (the
 * sheet), read only on the page.
 */
export default function ExtraCenterChips({
    centers,
    onRemove,
}: {
    centers: readonly Option[];
    onRemove?: (value: string) => void;
}) {
    return (
        <ul
            aria-label="Centros donde también marca"
            className="flex flex-wrap gap-2"
        >
            {centers.map((center) => (
                <ChosenChip
                    key={center.value}
                    label={center.label}
                    leading={<Building2 aria-hidden />}
                    {...(onRemove === undefined
                        ? {}
                        : {
                              removeLabel: `Quitar ${center.label}`,
                              onRemove: () => onRemove(center.value),
                          })}
                >
                    {onRemove !== undefined && (
                        <input
                            type="hidden"
                            name="centers[]"
                            value={center.value}
                        />
                    )}
                </ChosenChip>
            ))}
        </ul>
    );
}
