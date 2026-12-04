import KioskStepFrame from '@/components/attendance/kiosk-step-frame';
import Notice from '@/components/humetria/notice';
import { Button } from '@/components/ui/button';
import type { KioskPerson } from '@/lib/attendance/kiosk-badge';
import { dayLine, greeting } from '@/lib/attendance/kiosk-flow';
import { nextSteps } from '@/lib/attendance/next-step';

/**
 * Only after the PIN, the person's name (board «Sin teléfono»): their day in a line, the marks the server offers (the first one
 * large), their week, and «No soy yo», which clears the screen. Nothing is marked until they tap.
 */
export default function KioskGreeting({
    person,
    hour,
    refusal,
    busy,
    idle,
    onMark,
    onWeek,
    onLeave,
}: {
    person: KioskPerson;
    /** The hour of the center's clock, for «Buenos días». */
    hour: number;
    /** Why the mark tapped was not taken. */
    refusal: string | null;
    busy: boolean;
    idle: string | null;
    onMark: (type: string) => void;
    onWeek: () => void;
    onLeave: () => void;
}) {
    const { primary, others } = nextSteps(person.next);

    return (
        <KioskStepFrame
            title={greeting(hour, person.name)}
            lead={dayLine(person.marks)}
            idle={idle}
        >
            {refusal !== null && (
                <Notice
                    tone="warning"
                    size="portal"
                    className="w-full text-left"
                >
                    {refusal}
                </Notice>
            )}
            <div className="flex w-full max-w-md flex-col gap-3">
                {primary !== null && (
                    <Button
                        size="lg"
                        className="h-16 text-h3"
                        disabled={busy}
                        onClick={() => onMark(primary.type)}
                    >
                        {primary.label}
                    </Button>
                )}
                {others.map((step) => (
                    <Button
                        key={step.type}
                        variant="outline"
                        size="lg"
                        className="h-14 text-lead"
                        disabled={busy}
                        onClick={() => onMark(step.type)}
                    >
                        {step.label}
                    </Button>
                ))}
                <Button
                    variant="outline"
                    size="lg"
                    className="h-14 text-lead"
                    disabled={busy}
                    onClick={onWeek}
                >
                    Ver mi semana
                </Button>
                <Button
                    variant="ghost"
                    size="lg"
                    className="h-14 text-lead"
                    onClick={onLeave}
                >
                    No soy yo
                </Button>
            </div>
        </KioskStepFrame>
    );
}
