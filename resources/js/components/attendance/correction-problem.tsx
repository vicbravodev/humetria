import { CircleAlert } from 'lucide-react';
import { useState } from 'react';
import CorrectionRejectDialog from '@/components/attendance/correction-reject-dialog';
import { Button } from '@/components/ui/button';
import type { DayProblem } from '@/lib/attendance/correction-day';
import { markName } from '@/lib/attendance/next-step';
import type { CorrectionDetail } from '@/types';

/**
 * Why what is chosen would not stay in order (board 03). When one mark asked is the one that does not fit, it can be
 * rejected alone: the rest keep waiting and the person asks for the right one.
 */
export default function CorrectionProblem({
    detail,
    problem,
    canResolve,
}: {
    detail: CorrectionDetail;
    problem: DayProblem;
    canResolve: boolean;
}) {
    const [rejecting, setRejecting] = useState(false);
    const { culprit } = problem;

    return (
        <div
            role="alert"
            className="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-lg bg-risk-alto-bg px-4 py-3.5 text-sm text-risk-alto-fg"
        >
            <CircleAlert aria-hidden className="size-5 shrink-0" />
            <div className="min-w-0 flex-[1_1_16rem]">
                <strong className="font-semibold">{problem.title}</strong>
                <p className="text-pretty">{problem.text}</p>
            </div>
            {canResolve && culprit !== null && (
                <>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setRejecting(true)}
                    >
                        Rechazar solo{' '}
                        {culprit.type === 'break_end' ? 'el' : 'la'}{' '}
                        {markName(culprit.type).toLowerCase()}
                    </Button>
                    <CorrectionRejectDialog
                        detail={detail}
                        decisions={[{ id: culprit.id, approve: false }]}
                        open={rejecting}
                        onOpenChange={setRejecting}
                    />
                </>
            )}
        </div>
    );
}
