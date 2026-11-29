import { Badge } from '@/components/ui/badge';
import type { MyOnboardingStep } from '@/lib/hiring/my-onboarding';
import { cn } from '@/lib/utils';

/** The four steps of «Mi ingreso» with how each stands; touching one opens it. */
export default function PortalStepList({
    steps,
    current,
    onOpen,
}: {
    steps: MyOnboardingStep[];
    current: number;
    onOpen: (index: number) => void;
}) {
    return (
        <nav aria-label="Pasos de su ingreso">
            <ol className="flex flex-col card px-2 py-1">
                {steps.map((step, index) => (
                    <li key={step.key} className="border-b last:border-b-0">
                        <button
                            type="button"
                            aria-current={
                                index === current ? 'step' : undefined
                            }
                            onClick={() => onOpen(index)}
                            className={cn(
                                'flex min-h-12 w-full items-center justify-between gap-3 rounded-md px-2 text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
                                index === current && 'font-semibold',
                            )}
                        >
                            <span>{step.title}</span>
                            <Badge variant={step.done ? 'success' : 'warning'}>
                                {step.status}
                            </Badge>
                        </button>
                    </li>
                ))}
            </ol>
        </nav>
    );
}
