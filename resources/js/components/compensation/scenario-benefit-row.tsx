import { valueField } from '@/lib/compensation/money';
import { Trash2 } from 'lucide-react';
import TenureTableField from '@/components/compensation/tenure-table-field';
import FormField from '@/components/form-field';
import OptionCard from '@/components/humetria/option-card';
import { Button } from '@/components/ui/button';
import { signedYearly } from '@/lib/compensation/scenario-draft';
import type { TermChangeForm } from '@/lib/compensation/scenarios';

/**
 * A benefit the scenario changes, as a row to tick (board V4-Comp-Escenario): what it is today, what it adds a year and, while
 * ticked, its new value and seniority table. An unticked row stays on the list but is neither costed nor saved.
 */
export default function ScenarioBenefitRow({
    change,
    index,
    included,
    yearly,
    onToggle,
    onValue,
    onRemove,
}: {
    change: TermChangeForm;
    index: number;
    included: boolean;
    /** What it adds a year, as the server wrote it; unknown until it answers. */
    yearly: string | undefined;
    onToggle: () => void;
    onValue: (value: string) => void;
    onRemove: () => void;
}) {
    const field = `term_changes[${index}]`;

    return (
        <li>
            <OptionCard
                type="checkbox"
                value={change.benefit_id}
                checked={included}
                onChange={onToggle}
                hint={
                    change.current_text === null
                        ? 'Nueva en el contrato'
                        : `Hoy: ${change.current_text}`
                }
                trailing={
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label={`Quitar ${change.name}`}
                        onClick={onRemove}
                        className="-my-1.5"
                    >
                        <Trash2 />
                    </Button>
                }
                body={
                    <fieldset
                        disabled={!included}
                        hidden={!included}
                        className="grid gap-4 sm:pl-8"
                    >
                        <legend className="sr-only">
                            Lo que cambia de {change.name}
                        </legend>
                        <input
                            type="hidden"
                            name={`${field}[benefit_id]`}
                            value={change.benefit_id}
                        />
                        <div className="sm:max-w-[260px]">
                            <FormField
                                name={`${field}[value]`}
                                idPrefix="scenario"
                                {...valueField('Valor nuevo', change.unit)}
                                inputMode="decimal"
                                autoComplete="off"
                                value={change.value}
                                onChange={(event) =>
                                    onValue(event.target.value)
                                }
                            />
                        </div>
                        <details
                            open={change.tenure_table.length > 0}
                            className="group"
                        >
                            <summary className="flex min-h-11 cursor-pointer items-center text-sm font-medium text-primary">
                                Cambia con la antigüedad
                            </summary>
                            <TenureTableField
                                initial={change.tenure_table}
                                unit={change.unit}
                                error={undefined}
                                namePrefix={`${field}[tenure_table]`}
                            />
                        </details>
                    </fieldset>
                }
            >
                <span className="flex flex-wrap justify-between gap-x-4">
                    {change.name}
                    {included && yearly !== undefined && (
                        <span className="text-sm tabular-nums">
                            {signedYearly(yearly)}
                        </span>
                    )}
                </span>
            </OptionCard>
        </li>
    );
}
