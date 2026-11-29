import FlowProgress from '@/components/humetria/flow-progress';
import InputError from '@/components/humetria/input-error';
import OptionCard from '@/components/humetria/option-card';
import type { PortalCondition } from '@/types';

/**
 * One of the two questions (board LS-Portal): where the person is, the question in plain words and the DOF's three answers
 * as cards, nothing pre-chosen. It stays mounted while hidden, so the form sends both answers.
 */
export default function PortalQuestion({
    number,
    question,
    name,
    condition,
    hidden,
    error,
    onChoose,
}: {
    number: 1 | 2;
    question: string;
    name: string;
    condition: PortalCondition;
    hidden: boolean;
    error: string | undefined;
    onChoose: () => void;
}) {
    return (
        <fieldset hidden={hidden} className="flex flex-col gap-4">
            <FlowProgress
                label={`Pregunta ${number} de 2`}
                left={null}
                value={number}
                max={2}
                size="portal"
            />
            <legend className="sr-only">{question}</legend>
            <h1 className="text-question">{question}</h1>
            <div className="grid gap-2.5">
                {Object.entries(condition.options).map(([points, text]) => (
                    <OptionCard
                        key={points}
                        name={name}
                        value={points}
                        onChange={onChoose}
                        className="min-h-[60px]"
                    >
                        {text}
                    </OptionCard>
                ))}
            </div>
            <InputError message={error} />
        </fieldset>
    );
}
