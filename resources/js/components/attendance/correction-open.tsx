import { useState } from 'react';
import CorrectionBlocks from '@/components/attendance/correction-blocks';
import CorrectionDecision from '@/components/attendance/correction-decision';
import CorrectionMarks from '@/components/attendance/correction-marks';
import CorrectionProblem from '@/components/attendance/correction-problem';
import CorrectionSupport from '@/components/attendance/correction-support';
import DayCompare from '@/components/attendance/day-compare';
import { approveAll, judge } from '@/lib/attendance/correction-day';
import type { CorrectionDetail } from '@/types';

/**
 * A day that waits (boards 02 and 03): the three blocks, the day before and after on one scale, each mark with its
 * decision, why it would not stay in order if so, what backs it and the decision. What is chosen starts as all approved.
 */
export default function CorrectionOpen({
    detail,
    canResolve,
}: {
    detail: CorrectionDetail;
    canResolve: boolean;
}) {
    const [approvals, setApprovals] = useState(() => approveAll(detail));
    const verdict = judge(detail, approvals);
    const anchor = detail.items.find((item) => item.id === detail.id);

    return (
        <>
            <CorrectionBlocks detail={detail} verdict={verdict} />
            <DayCompare detail={detail} verdict={verdict} />
            <CorrectionMarks
                detail={detail}
                approvals={approvals}
                onChange={canResolve ? setApprovals : null}
            />
            {verdict.problem !== null && (
                <CorrectionProblem
                    detail={detail}
                    problem={verdict.problem}
                    canResolve={canResolve}
                />
            )}
            {detail.support !== null && anchor !== undefined && (
                <CorrectionSupport
                    support={detail.support}
                    type={anchor.type}
                    date={detail.day}
                />
            )}
            {canResolve ? (
                <CorrectionDecision
                    detail={detail}
                    approvals={approvals}
                    verdict={verdict}
                />
            ) : (
                <p className="border-t pt-5 text-sm text-muted-foreground">
                    Solo el dueño y RH resuelven las solicitudes.
                </p>
            )}
        </>
    );
}
