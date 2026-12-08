import { CircleAlert, CircleCheck } from 'lucide-react';
import type { PunchFeedback as Feedback } from '@/lib/attendance/punch-state';
import { cn } from '@/lib/utils';

const TONES = {
    done: 'bg-accent',
    // Nothing went wrong: the person did not confirm, and nothing was marked (board 3).
    warning: 'bg-warning text-warning-foreground',
    error: 'bg-risk-alto-bg text-risk-alto-fg',
};

/**
 * How the last action went, in a band of its own (boards P2 to P4): done, or why not and what to do. A verification the
 * person did not confirm is a warning over the same screen, its first sentence in bold (board 3).
 */
export default function PunchFeedback({
    feedback,
}: {
    feedback: Feedback | null;
}) {
    if (feedback === null) {
        return null;
    }

    const done = feedback.kind === 'done';
    const tone = done
        ? 'done'
        : feedback.reason === 'cancelled'
          ? 'warning'
          : 'error';
    const Icon = done ? CircleCheck : CircleAlert;
    const [lead, ...rest] =
        tone === 'warning' ? feedback.text.split('. ') : [feedback.text];

    return (
        <p
            role={done ? 'status' : 'alert'}
            className={cn(
                'flex items-start gap-3 rounded-xl px-4 py-3.5 text-base',
                TONES[tone],
            )}
        >
            <Icon
                aria-hidden
                className={cn('mt-0.5 size-5 shrink-0', done && 'text-primary')}
            />
            <span>
                {rest.length === 0 ? (
                    lead
                ) : (
                    <>
                        <b>{lead}.</b> {rest.join('. ')}
                    </>
                )}
            </span>
        </p>
    );
}
