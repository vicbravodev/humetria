import { Link } from '@inertiajs/react';
import { useState } from 'react';
import PunchConfirmSheet from '@/components/attendance/punch-confirm-sheet';
import { Button } from '@/components/ui/button';
import type { ReturnReasonForm } from '@/hooks/use-return-reason';
import { suggestedSteps } from '@/lib/attendance/next-step';
import type { MarkType, Step } from '@/lib/attendance/next-step';
import { stepDay } from '@/lib/attendance/punch';
import type { PunchToday, Signer } from '@/lib/attendance/punch';

const SMALL = 'h-11 w-full text-base';

/**
 * The steps inside the card of the day (boards 1 and 2): the big button of the step that helps now and the others as links under
 * it (spec 4); a step taken early asks first in a sheet. The day ended offers «Regresé a trabajar» and «Ver mi semana» under it;
 * «Regresé a trabajar» asks why first, in its form. No button names a way to verify nor carries its icon; the page never
 * advances on its own.
 */
export default function PunchButton({
    person,
    today,
    weekUrl,
    returning,
    onMark,
}: {
    person: Signer;
    today: PunchToday | null;
    weekUrl: string;
    returning: ReturnReasonForm;
    onMark: (type: MarkType) => void;
}) {
    const [asking, setAsking] = useState<Step | null>(null);
    const day = stepDay(person.next, today);
    const { primary, others, confirm } = suggestedSteps(day);
    const tap = (step: Step) => {
        if (step.type === 'start' && day.returning) {
            returning.ask();
        } else if (confirm.includes(step.type)) {
            setAsking(step);
        } else {
            onMark(step.type);
        }
    };

    return (
        <div className="flex flex-col gap-2">
            {primary === null ? (
                <>
                    {others.map((step) => (
                        <Button
                            key={step.type}
                            variant="outline"
                            className="h-12 w-full text-base"
                            onClick={() => tap(step)}
                        >
                            {step.label}
                        </Button>
                    ))}
                    <Button asChild variant="link" className={SMALL}>
                        <Link href={weekUrl}>Ver mi semana</Link>
                    </Button>
                </>
            ) : (
                <>
                    <Button
                        className="h-14 w-full text-lead font-semibold"
                        onClick={() => tap(primary)}
                    >
                        {primary.label}
                    </Button>
                    {others.map((step) => (
                        <Button
                            key={step.type}
                            variant="link"
                            className={SMALL}
                            onClick={() => tap(step)}
                        >
                            {step.label}
                        </Button>
                    ))}
                </>
            )}
            <PunchConfirmSheet
                step={asking}
                today={today}
                onBreak={day.next.includes('break_end')}
                onConfirm={(step) => {
                    setAsking(null);
                    onMark(step.type);
                }}
                onClose={() => setAsking(null)}
            />
        </div>
    );
}
