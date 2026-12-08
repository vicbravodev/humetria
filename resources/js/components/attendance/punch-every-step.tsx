import { ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { MarkType } from '@/lib/attendance/next-step';
import type { OfflineSteps } from '@/lib/attendance/punch-offline';
import { cn } from '@/lib/utils';

/**
 * Marcar without a connection (spec 4), the only place every mark is offered: the step the phone last knew first, big, and the
 * others under «Otra marca»; with nothing recent known, «Entrada» and «Salida», and «Marcas de comida» folded. Nothing is
 * refused: every mark is one tap away.
 */
export default function PunchEveryStep({
    steps,
    onMark,
}: {
    steps: OfflineSteps;
    onMark: (type: MarkType) => void;
}) {
    const [first, ...rest] = steps.shown;

    return (
        <div className="flex flex-col gap-2.5">
            <div
                className={cn(
                    'grid gap-2.5',
                    steps.shown.length > 1 && 'grid-cols-2',
                )}
            >
                {first !== undefined && (
                    <Button
                        className="h-14 text-lead font-semibold"
                        onClick={() => onMark(first.type)}
                    >
                        {first.label}
                    </Button>
                )}
                {rest.map((step) => (
                    <Button
                        key={step.type}
                        variant="outline"
                        className="h-14 text-lead font-semibold"
                        onClick={() => onMark(step.type)}
                    >
                        {step.label}
                    </Button>
                ))}
            </div>
            <details className="group">
                <summary className="flex min-h-12 cursor-pointer list-none items-center justify-center gap-2 rounded-xl text-base font-medium text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring [&::-webkit-details-marker]:hidden">
                    {steps.folded.title}
                    <ChevronRight
                        aria-hidden
                        className="size-5 transition-transform duration-base ease-out group-open:rotate-90 motion-reduce:transition-none"
                    />
                </summary>
                <div className="mt-2 grid grid-cols-2 gap-2.5">
                    {steps.folded.steps.map((step) => (
                        <Button
                            key={step.type}
                            variant="outline"
                            className="h-12 text-base"
                            onClick={() => onMark(step.type)}
                        >
                            {step.label}
                        </Button>
                    ))}
                </div>
            </details>
        </div>
    );
}
