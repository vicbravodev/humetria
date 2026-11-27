import OptionCardGroup from '@/components/humetria/option-card-group';
import { ITEMS_57 } from '@/lib/disclosure';

/** Which of the six things of 5.7 a means covered, the policy marked at first (criterio C-52). */
export default function CoveredItemsField({
    error,
}: {
    error: string | undefined;
}) {
    return (
        <OptionCardGroup
            type="checkbox"
            name="covered_items[]"
            legend="Qué cubrió (numeral 5.7)"
            options={ITEMS_57.map(({ value, label }) => ({
                value,
                label: (
                    <span>
                        <span className="mr-1 font-medium">{value})</span>
                        {label}
                    </span>
                ),
            }))}
            defaultValue="a"
            error={error}
        />
    );
}
