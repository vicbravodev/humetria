import AssessmentResult from '@/components/seating/assessment-result';
import type { AssessmentRecord, MeasureSuggestions } from '@/types';
import Notice from '@/components/humetria/notice';

/**
 * Over the conditions: the result once signed; in a draft (board LS-Evaluacion), where its conditions come from. When HR
 * exempted the position from the seat, its reason goes first, for the Comisión to weigh and object to in the minutes
 * (criterio C-03).
 */
export default function AssessmentLead({
    assessment,
    suggestions,
    exemptReason,
}: {
    assessment: AssessmentRecord;
    suggestions: MeasureSuggestions | null;
    exemptReason: string | null;
}) {
    return (
        <>
            {exemptReason !== null && (
                <Notice tone="info" data-test="exempt-reason">
                    <strong>Este puesto no lleva asiento:</strong> RH declaró
                    que la naturaleza del trabajo no lo permite. Su razón: «
                    {exemptReason}». La evaluación se hace igual; si la Comisión
                    no está de acuerdo, lo anota en el acta.
                </Notice>
            )}
            {assessment.status === 'signed' ? (
                <AssessmentResult
                    assessment={assessment}
                    suggestions={suggestions}
                />
            ) : (
                <Notice tone="info">
                    Cinco condicionantes vienen del puesto y dos de lo que
                    contestó la persona. Confírmalas o corrígelas: el cambio
                    queda registrado.
                </Notice>
            )}
        </>
    );
}
