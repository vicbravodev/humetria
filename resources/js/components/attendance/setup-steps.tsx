import SetupStepRow from '@/components/attendance/setup-step-row';
import { setupSteps } from '@/lib/attendance/setup';
import type { AttendanceSetup } from '@/types';

/** The four steps to the first mark, one under another: the first one still open is the one to do now. */
export default function SetupSteps({ setup }: { setup: AttendanceSetup }) {
    const steps = setupSteps(setup);
    const current = steps.find((step) => !step.complete)?.key;

    return (
        <ol aria-label="Pasos de la puesta en marcha" className="divide-y card">
            {steps.map((step, i) => (
                <SetupStepRow
                    key={step.key}
                    step={step}
                    number={i + 1}
                    current={step.key === current}
                />
            ))}
        </ol>
    );
}
