import { averageText, recommendationTag } from '@/lib/recruitment/candidate';
import type { BadgeTone } from '@/lib/recruitment/candidate';
import type { ProfileInterview, ProfileScorecard } from '@/types';

export type Recommendation = ProfileScorecard['recommendation'];

const ORDER: Recommendation[] = ['strong_no', 'no', 'yes', 'strong_yes'];

/** The overall call of whoever interviews, with no middle point. */
export const RECOMMENDATIONS: { value: Recommendation; label: string }[] =
    ORDER.map((value) => ({ value, label: recommendationTag(value).label }));

/** The four levels of a question, each with its anchor: «3 · Lo hace solo». */
export function scaleOf(anchors: string[]): { value: string; label: string }[] {
    return anchors.map((anchor, index) => ({
        value: `${index + 1}`,
        label: `${index + 1} · ${anchor}`,
    }));
}

const WAITING: ScorecardRow['tag'] = {
    label: 'Por enviar',
    variant: 'secondary',
};
const SENT: ScorecardRow['tag'] = { label: 'Enviada', variant: 'secondary' };

export type ScorecardRow = {
    key: string;
    who: string;
    stage: string;
    tag: { label: string; variant: BadgeTone };
    score: string;
    notes: string | null;
};

/**
 * The rows of «Evaluaciones de quienes entrevistan»: the scorecards the viewer may read, then each interviewer still to
 * send theirs («Por enviar») and each one sent that stays hidden until the viewer sends theirs («Enviada»).
 */
export function scorecardRows(
    scorecards: ProfileScorecard[],
    interviews: ProfileInterview[],
): ScorecardRow[] {
    const read = scorecards.map((card, index) => ({
        key: `card-${index}`,
        who: card.who,
        stage: card.stage,
        tag: recommendationTag(card.recommendation),
        score: averageText(card.average),
        notes: card.notes,
    }));
    const waiting = interviews.flatMap((interview) =>
        interview.interviewers
            .filter((person) => person.status !== 'shown')
            .map((person, index) => ({
                key: `${interview.id}-${index}`,
                who: person.name,
                stage: `${interview.stage} · ${interview.when}`,
                tag: person.status === 'pending' ? WAITING : SENT,
                score: '—',
                notes: null,
            })),
    );

    return [...read, ...waiting];
}
