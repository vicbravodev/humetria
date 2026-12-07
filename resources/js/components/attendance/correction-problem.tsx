import Notice from '@/components/humetria/notice';
import type { DayProblem } from '@/lib/attendance/correction-day';

/** Why what is chosen would not stay in order (board 03); what to do about it is at the foot. */
export default function CorrectionProblem({
    problem,
}: {
    problem: DayProblem;
}) {
    return (
        <Notice role="alert">
            <p>
                <strong>{problem.title}</strong>
            </p>
            <p className="text-pretty">{problem.text}</p>
        </Notice>
    );
}
