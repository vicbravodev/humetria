import { cn } from '@/lib/utils';
import type { StageState } from '@/types';

const TONES: Record<StageState, string> = {
    done: 'bg-primary',
    current: 'bg-card ring-2 ring-primary ring-inset',
    pending: 'bg-track',
};

/**
 * The six stages of a route as a short bar (board V2-Panel), 16 px a segment: filled when done, outlined where the center
 * is, empty ahead; also how many of a few levels something reached (the evidence of a day, three). The line beside it says the same in words, so the bar is not read aloud. `wide` fills its row, one segment
 * per stage over the name of each (the four stages of a complaint).
 */
export default function StageBar({
    states,
    wide = false,
}: {
    states: StageState[];
    wide?: boolean;
}) {
    return (
        <div
            aria-hidden
            data-slot="stage-bar"
            className={cn(
                'grid',
                wide
                    ? 'w-full auto-cols-fr grid-flow-col gap-2'
                    : 'w-fit auto-cols-4 grid-flow-col gap-[3px]',
            )}
        >
            {states.map((state, index) => (
                <span
                    // The stages never move: their place is who they are.
                    key={`stage-${index + 1}`}
                    data-state={state}
                    className={cn('h-2 rounded-full', TONES[state])}
                />
            ))}
        </div>
    );
}
