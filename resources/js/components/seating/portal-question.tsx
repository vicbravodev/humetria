import InputError from '@/components/humetria/input-error';
import OptionCard from '@/components/humetria/option-card';
import { cn } from '@/lib/utils';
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
            <p className="text-base text-muted-foreground">
                Pregunta {number} de 2
            </p>
            <div aria-hidden className="grid grid-cols-2 gap-1.5">
                {[1, 2].map((step) => (
                    <span
                        key={step}
                        className={cn(
                            'h-1.5 rounded-full',
                            step <= number ? 'bg-primary' : 'bg-muted',
                        )}
                    />
                ))}
            </div>
            <legend className="sr-only">{question}</legend>
            <h1 className="text-[22px] leading-[30px] font-semibold">
                {question}
            </h1>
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
