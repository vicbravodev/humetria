import { Link } from '@inertiajs/react';
import { Fingerprint } from 'lucide-react';
import { useState } from 'react';
import PunchConfirmSheet from '@/components/attendance/punch-confirm-sheet';
import PunchEveryStep from '@/components/attendance/punch-every-step';
import PunchReturnForm from '@/components/attendance/punch-return-form';
import { Button } from '@/components/ui/button';
import type { ReturnReasonForm } from '@/hooks/use-return-reason';
import { suggestedSteps } from '@/lib/attendance/next-step';
import type { MarkType, Step } from '@/lib/attendance/next-step';
import { stepDay } from '@/lib/attendance/punch';
import type { PunchToday, Signer } from '@/lib/attendance/punch';
import { cn } from '@/lib/utils';

/**
 * The steps at the foot of Marcar, compact so the content is seen (hallazgo 16). Nobody known: the four in two rows. A
 * person known: the big button of the step that helps now and the others smaller, two per row (spec 4); a step taken early
 * asks first in a sheet, and the day ended offers «Ver mi semana». «Regresé a trabajar» asks why first, in its form, which also
 * opens when the server says a start is a return. Each asks for their fingerprint, face or PIN; the page never advances on its own.
 */
export default function PunchButton({
    person,
    today,
    weekUrl,
    returning,
    onMark,
}: {
    person: Signer | null;
    today: PunchToday | null;
    weekUrl: string;
    returning: ReturnReasonForm;
    /** `afresh`: a return, whose code is read again if it was read in the app. */
    onMark: (type: MarkType, afresh?: boolean) => void;
}) {
    const [asking, setAsking] = useState<Step | null>(null);
    const reason = (
        <PunchReturnForm
            form={returning}
            onSend={() => onMark('start', true)}
        />
    );

    if (person === null) {
        return (
            <>
                <PunchEveryStep onMark={onMark} />
                {reason}
            </>
        );
    }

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
        <>
            {primary === null ? (
                <Button
                    asChild
                    variant="outline"
                    className="h-12 w-full text-base"
                >
                    <Link href={weekUrl}>Ver mi semana</Link>
                </Button>
            ) : (
                <Button
                    className="h-14 w-full text-lead font-semibold"
                    onClick={() => tap(primary)}
                >
                    <Fingerprint aria-hidden className="size-5" />
                    {primary.label}
                </Button>
            )}
            {others.length > 0 && (
                <div
                    className={cn(
                        'grid gap-2.5',
                        others.length > 1 && 'grid-cols-2',
                    )}
                >
                    {others.map((step) => (
                        <Button
                            key={step.type}
                            variant="outline"
                            className="h-12 text-base"
                            onClick={() => tap(step)}
                        >
                            {step.label}
                        </Button>
                    ))}
                </div>
            )}
            <PunchConfirmSheet
                step={asking}
                today={today}
                onConfirm={(step) => {
                    setAsking(null);
                    onMark(step.type);
                }}
                onClose={() => setAsking(null)}
            />
            {reason}
        </>
    );
}
