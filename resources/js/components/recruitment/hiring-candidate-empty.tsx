import { CalendarClock, FileSearch } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import type { HiringCandidate } from '@/types';

/**
 * The page of a candidate before it has anything for the boss to read (no CV, answers, reading of the AI, scorecard nor
 * evaluation to give): what comes next, with the day of their interview when there is one. Nothing otherwise.
 */
export default function HiringCandidateEmpty({
    candidate,
}: {
    candidate: HiringCandidate;
}) {
    const empty =
        candidate.cv === null &&
        candidate.ai === null &&
        candidate.answers.length === 0 &&
        candidate.evaluation === null &&
        candidate.scorecards.length === 0;

    if (!empty) {
        return null;
    }

    return candidate.interview === null ? (
        <EmptyState icon={FileSearch} title="Aún no tiene CV ni respuestas">
            Recursos Humanos le avisará cuando le toque evaluar a esta persona.
        </EmptyState>
    ) : (
        <EmptyState icon={CalendarClock} title="Aún no tiene CV ni respuestas">
            Su entrevista es el {candidate.interview.when}. Recursos Humanos le
            avisará cuando le toque evaluar a esta persona.
        </EmptyState>
    );
}
