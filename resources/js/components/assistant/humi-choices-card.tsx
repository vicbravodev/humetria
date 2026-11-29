import { useId } from 'react';
import OptionCard from '@/components/humetria/option-card';
import type { ChoiceState } from '@/lib/assistant/chosen-choice';
import type { ToolCard } from '@/lib/assistant/tool-cards';

/**
 * The question Humi asks when it is not sure what the person meant, with an option per button: a press sends the text of
 * the option as the person's own message. Once the person has answered it stays as a record, with the pressed one marked.
 */
export default function HumiChoicesCard({
    card,
    choice,
}: {
    card: Extract<ToolCard, { render: 'choices' }>;
    choice: ChoiceState;
}) {
    const name = useId();

    return (
        <div
            role="radiogroup"
            aria-label={card.title}
            className="humi-enter flex flex-col gap-3 rounded-lg border bg-card p-4"
        >
            <p className="text-base font-medium">{card.title}</p>
            <div className="flex flex-wrap gap-2">
                {card.rows.map((row) => (
                    <OptionCard
                        key={row.text}
                        name={name}
                        value={row.text}
                        checked={choice.chosen === row.text}
                        disabled={choice.disabled}
                        onChange={() => choice.onPick(row.text)}
                        hideInput
                        compact
                        className="inline-flex text-left"
                    >
                        {row.label}
                    </OptionCard>
                ))}
            </div>
        </div>
    );
}
