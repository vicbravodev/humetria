import { Clock, Coffee, Flag, LogIn, PenLine } from 'lucide-react';
import type { ReactNode } from 'react';
import ToneTile from '@/components/humetria/tone-tile';
import type { Tone } from '@/components/humetria/tone-tile';
import type { DayStatus } from '@/lib/attendance/punch-view';

const LOOKS = {
    ready: { icon: LogIn, tone: 'accent' },
    working: { icon: Clock, tone: 'accent' },
    break: { icon: Coffee, tone: 'warning' },
    done: { icon: Flag, tone: 'accent' },
    agreement: { icon: PenLine, tone: 'accent' },
} as const satisfies Record<
    DayStatus['kind'] | 'agreement',
    { icon: unknown; tone: Tone }
>;

/**
 * Where the person's day stands (boards 1, 2 and 4): an icon in the tone of the moment, the state in bold and, when the screen
 * knows it, one line under it; then what the card holds (the hours worked, the steps). An agreement to sign is a state too.
 */
export default function DayStatusCard({
    status,
    children,
}: {
    status: {
        kind: DayStatus['kind'] | 'agreement';
        title: string;
        text: string | null;
    };
    children?: ReactNode;
}) {
    const { icon, tone } = LOOKS[status.kind];

    return (
        <section
            aria-label="Su jornada"
            className="flex flex-col gap-4 card p-6"
        >
            <div className="flex items-center gap-4">
                <ToneTile icon={icon} tone={tone} />
                <div className="flex min-w-0 flex-col">
                    <p className="text-h3">{status.title}</p>
                    {status.text !== null && (
                        <p className="text-base text-muted-foreground">
                            {status.text}
                        </p>
                    )}
                </div>
            </div>
            {children}
        </section>
    );
}
