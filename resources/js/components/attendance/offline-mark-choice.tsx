import { Checkbox } from '@/components/ui/checkbox';

/** The box that chooses a mark to mark correct with others; off for one with a flag, which is opened one by one. */
export default function OfflineMarkChoice({
    name,
    flagged,
    checked,
    onCheck,
}: {
    name: string;
    flagged: boolean;
    checked: boolean;
    onCheck: (checked: boolean) => void;
}) {
    return (
        <label className="flex size-11 shrink-0 cursor-pointer items-start justify-center pt-4 pl-1 @xl:self-center @xl:pt-0">
            <Checkbox
                checked={checked}
                disabled={flagged}
                onCheckedChange={(value) => onCheck(value === true)}
                aria-label={
                    flagged
                        ? `No se puede elegir la marca de ${name}: trae banderas`
                        : `Elegir la marca de ${name}`
                }
            />
        </label>
    );
}
