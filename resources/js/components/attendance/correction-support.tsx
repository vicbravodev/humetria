import {
    CalendarClock,
    Clock,
    History,
    Repeat,
    Smartphone,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { supportFacts } from '@/lib/attendance/correction-support';
import type { SupportFact } from '@/lib/attendance/correction-support';
import type { CorrectionSupport as Support } from '@/types';

const ICONS: Record<SupportFact['kind'], LucideIcon> = {
    schedule: CalendarClock,
    pattern: Repeat,
    phone: Smartphone,
    history: History,
    clock: Clock,
};

/**
 * «Qué la respalda» (board Corrección): what the person's own record says around the request, one fact per line with its
 * icon, without a verdict: RH weighs it.
 */
export default function CorrectionSupport({
    support,
    type,
    date,
}: {
    support: Support;
    type: string;
    /** The day of the request («Y-m-d»), whose weekday the pattern names. */
    date: string;
}) {
    return (
        <section
            aria-labelledby="que-la-respalda"
            className="flex flex-col gap-3"
        >
            <h3 id="que-la-respalda" className="text-card-title">
                Qué la respalda
            </h3>
            <ul className="flex flex-col gap-2.5">
                {supportFacts(support, type, date).map((fact) => {
                    const Icon = ICONS[fact.kind];

                    return (
                        <li key={fact.text} className="flex items-start gap-3">
                            <Icon
                                aria-hidden
                                className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                            />
                            <span className="ph-mask text-pretty">
                                {fact.text}
                            </span>
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}
