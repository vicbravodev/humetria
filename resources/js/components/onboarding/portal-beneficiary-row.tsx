import { Trash2 } from 'lucide-react';
import PortalTextField from '@/components/onboarding/portal-text-field';
import { Button } from '@/components/ui/button';
import type { BeneficiaryRow } from '@/hooks/use-my-onboarding-form';

/** One beneficiary: name and share, then relationship, and how to take them off. */
export default function PortalBeneficiaryRow({
    row,
    at,
    errors,
}: {
    row: BeneficiaryRow;
    at: {
        index: number;
        onChange: (row: BeneficiaryRow) => void;
        onRemove: () => void;
    };
    errors: Partial<Record<string, string>>;
}) {
    const key = `beneficiaries.${at.index}`;
    const id = `beneficiary-${at.index}`;

    return (
        <article className="grid grid-cols-[minmax(0,1fr)_96px] items-end gap-3 card p-4">
            <PortalTextField
                id={`${id}-name`}
                label="Nombre"
                value={row.name}
                error={errors[`${key}.name`]}
                onChange={(name) => at.onChange({ ...row, name })}
            />
            <PortalTextField
                id={`${id}-percent`}
                label="%"
                value={row.percent}
                error={errors[`${key}.percent`]}
                numeric
                onChange={(percent) => at.onChange({ ...row, percent })}
            />
            <PortalTextField
                id={`${id}-relationship`}
                label="Parentesco"
                value={row.relationship}
                error={errors[`${key}.relationship`]}
                onChange={(relationship) =>
                    at.onChange({ ...row, relationship })
                }
            />
            <Button
                type="button"
                variant="ghost"
                className="size-12"
                aria-label={`Quitar a ${row.name === '' ? 'esta persona' : row.name}`}
                onClick={at.onRemove}
            >
                <Trash2 aria-hidden className="size-5" />
            </Button>
        </article>
    );
}
