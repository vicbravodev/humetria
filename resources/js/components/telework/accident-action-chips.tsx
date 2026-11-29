import OptionCard from '@/components/humetria/option-card';
import SteadyText from '@/components/humetria/steady-text';
import type { Choice } from '@/types';

/**
 * What was done about an accident, as checkbox chips in a row (board V3-Aviso): native checkboxes sent as `actions[]`, with
 * a 44 px touch target; the chosen ones take the accent.
 */
export default function AccidentActionChips({
    choices,
    chosen,
    onChange,
}: {
    choices: Choice[];
    chosen: string[];
    onChange: (chosen: string[]) => void;
}) {
    return (
        <fieldset className="flex flex-col gap-2">
            <legend className="sr-only">Qué se hizo</legend>
            <div className="flex flex-wrap gap-2">
                {choices.map((choice) => (
                    <OptionCard
                        key={choice.value}
                        type="checkbox"
                        name="actions[]"
                        value={choice.value}
                        checked={chosen.includes(choice.value)}
                        onChange={(checked) =>
                            onChange(
                                checked
                                    ? [...chosen, choice.value]
                                    : chosen.filter(
                                          (value) => value !== choice.value,
                                      ),
                            )
                        }
                        compact
                        className="inline-flex gap-2.5"
                    >
                        <SteadyText text={choice.label} weight="medium" />
                    </OptionCard>
                ))}
            </div>
        </fieldset>
    );
}
