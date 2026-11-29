import ChosenChip from '@/components/humetria/chosen-chip';
import type { Option } from '@/lib/option-search';

/** The centers or areas a roster invites, each with the way to take it away. */
export default function ChosenList({
    label,
    chosen,
    onRemove,
}: {
    label: string;
    chosen: Option[];
    onRemove: (value: string) => void;
}) {
    if (chosen.length === 0) {
        return null;
    }

    return (
        <ul aria-label={label} className="flex flex-wrap gap-2">
            {chosen.map((option) => (
                <ChosenChip
                    key={option.value}
                    label={option.label}
                    onRemove={() => onRemove(option.value)}
                />
            ))}
        </ul>
    );
}
