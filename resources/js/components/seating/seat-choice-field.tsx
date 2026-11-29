import OptionCardGroup from '@/components/humetria/option-card-group';
import type { SeatOption } from '@/types';

/** One value out of a short fixed list, as choice cards (kind, use, condition of a seat). */
export default function SeatChoiceField({
    name,
    legend,
    options,
    value,
    error,
}: {
    name: string;
    legend: string;
    options: SeatOption[];
    value: string | undefined;
    error: string | undefined;
}) {
    return (
        <OptionCardGroup
            name={name}
            legend={legend}
            columns={2}
            options={options}
            defaultValue={value}
            error={error}
        />
    );
}
