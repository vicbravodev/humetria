import AssessmentResult from '@/components/seating/assessment-result';
import type { AssessmentRecord, MeasureSuggestions } from '@/types';
import Notice from '@/components/humetria/notice';

/** Over the conditions: the result once signed; in a draft (board LS-Evaluacion), where its conditions come from. */
export default function AssessmentLead({
    assessment,
    suggestions,
}: {
    assessment: AssessmentRecord;
    suggestions: MeasureSuggestions | null;
}) {
    if (assessment.status === 'signed') {
        return (
            <AssessmentResult
                assessment={assessment}
                suggestions={suggestions}
            />
        );
    }

    return (
        <Notice tone="info">
            Cinco condicionantes vienen del puesto y dos de lo que contestó la
            persona. Confírmalas o corrígelas: el cambio queda registrado.
        </Notice>
    );
}
