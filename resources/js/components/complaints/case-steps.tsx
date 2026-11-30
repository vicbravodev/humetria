import StageBar from '@/components/humetria/stage-bar';
import type { CaseStep } from '@/lib/complaints/deadline';
import type { StageState } from '@/types';

/** Where each step stands: done, the first one not done is where the case is, the rest are ahead. */
function stagesOf(steps: CaseStep[]): StageState[] {
    const current = steps.findIndex((step) => !step.done);

    return steps.map((step, index) => {
        if (step.done) {
            return 'done';
        }

        return index === current ? 'current' : 'pending';
    });
}

/** Recibida → Acuse enviado → En revisión → Cerrada (board V4-Quejas-Caso), with the day of each step when it is kept. */
export default function CaseSteps({ steps }: { steps: CaseStep[] }) {
    return (
        <div className="flex flex-col gap-2">
            <StageBar states={stagesOf(steps)} wide />
            <ol
                aria-label="Etapas del caso"
                className="grid auto-cols-fr grid-flow-col gap-x-2"
            >
                {steps.map((step) => (
                    <li key={step.label} className="text-sm">
                        <span className="font-medium">{step.label}</span>
                        {step.day !== null && (
                            <span className="block text-muted-foreground">
                                {step.day}
                            </span>
                        )}
                        <span className="sr-only">
                            {step.done ? ': hecho' : ': pendiente'}
                        </span>
                    </li>
                ))}
            </ol>
        </div>
    );
}
