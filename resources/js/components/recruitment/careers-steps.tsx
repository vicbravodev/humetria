import StepNumber from '@/components/humetria/step-number';
import type { CareersStep } from '@/types';

/** «Qué pasa después de postularse»: the company's steps, each with its time, as numbered cards. */
export default function CareersSteps({ steps }: { steps: CareersStep[] }) {
    return (
        <ol className="grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-4">
            {steps.map((step, index) => (
                <li key={step.title} className="flex flex-col gap-2 card p-6">
                    <StepNumber number={index + 1} />
                    <h3 className="text-card-title">{step.title}</h3>
                    {step.text !== null && (
                        <p className="text-base text-muted-foreground">
                            {step.text}
                        </p>
                    )}
                    <span className="text-sm font-semibold">{step.time}</span>
                </li>
            ))}
        </ol>
    );
}
