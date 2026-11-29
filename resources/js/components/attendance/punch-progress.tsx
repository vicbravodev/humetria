import StepNumber from '@/components/humetria/step-number';
import WorkerFrame from '@/components/worker-frame';
import { TIME_RECORD } from '@/lib/attendance/punch-view';
import { phaseRows } from '@/lib/attendance/punch-phase';
import type { PhaseRow, PunchPhase } from '@/lib/attendance/punch-phase';
import { cn } from '@/lib/utils';

// The shape of the "h" in the logo: up one leg, over the arch, down the other (ArcMeter).
const ARC = 'M10 49V33A22 22 0 0 1 54 33V49';

const STATE: Record<PhaseRow['state'], string> = {
    done: 'hecho',
    current: 'en curso',
    pending: 'pendiente',
};

/**
 * While the mark is checked (board «Asistencia: verificando la marca»): the arch of the logo with a stretch running along
 * it, the title and the line centered, and the three tests in a card, each with its state written as well as drawn. With
 * reduced motion everything is still.
 */
export default function PunchProgress({
    company,
    phase,
}: {
    company: string;
    phase: PunchPhase;
}) {
    return (
        <WorkerFrame company={company} area={TIME_RECORD} centered>
            <div
                role="status"
                className="flex w-full max-w-md flex-col items-center gap-4 text-center"
            >
                <svg
                    viewBox="0 5 64 46"
                    aria-hidden
                    className="block h-[113px] w-[156px] overflow-visible"
                >
                    <path
                        d={ARC}
                        fill="none"
                        className="stroke-track"
                        strokeWidth={5.22}
                        strokeLinecap="round"
                        pathLength={100}
                    />
                    <path
                        d={ARC}
                        fill="none"
                        className="arc-chase stroke-primary"
                        strokeWidth={5.22}
                        strokeLinecap="round"
                        pathLength={100}
                    />
                </svg>
                <h1 className="text-title-portal">Verificando</h1>
                <p className="max-w-xs text-lead text-muted-foreground">
                    Comprobamos el código y su ubicación. Con una conexión lenta
                    puede tardar unos segundos.
                </p>
                <ol className="mt-2 flex w-full flex-col gap-3.5 card p-6 text-left">
                    {phaseRows(phase).map(({ label, state }, index) => (
                        <li
                            key={label}
                            aria-current={
                                state === 'current' ? 'step' : undefined
                            }
                            className={cn(
                                'flex items-center gap-3 text-lead',
                                state === 'current' && 'font-medium',
                                state === 'pending' && 'text-muted-foreground',
                            )}
                        >
                            {state === 'done' ? (
                                <StepNumber
                                    number={index + 1}
                                    tone="done"
                                    size="sm"
                                />
                            ) : (
                                <span
                                    aria-hidden
                                    className={cn(
                                        'size-6 shrink-0 rounded-full border-2',
                                        state === 'current'
                                            ? 'animate-spin border-input border-t-primary motion-reduce:animate-none'
                                            : 'border-track',
                                    )}
                                />
                            )}
                            {label}
                            <span className="sr-only">: {STATE[state]}</span>
                        </li>
                    ))}
                </ol>
            </div>
        </WorkerFrame>
    );
}
