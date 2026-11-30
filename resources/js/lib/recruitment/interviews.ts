import type {
    InterviewKitStage,
    ProfileInterview,
    ProfileScheduling,
} from '@/types';

/** «2 preguntas», and «· fijo» once a scorecard of the stage was sent. */
export function kitLine(kit: InterviewKitStage): string {
    const count = kit.questions.length;
    const questions =
        count === 0
            ? 'Sin preguntas'
            : count === 1
              ? '1 pregunta'
              : `${count} preguntas`;

    return kit.locked
        ? `${questions} · fijo: ya tiene evaluaciones`
        : questions;
}

/** What the button of a kit does: read it once fixed, else write it. */
export function kitAction(kit: InterviewKitStage): string {
    if (kit.locked) {
        return 'Ver kit';
    }

    return kit.questions.length === 0 ? 'Armar kit' : 'Editar kit';
}

/** What the fields of the interview sheet start with: those of the interview being moved, or empty for a new one. */
export function interviewFieldValues(interview: ProfileInterview | null): {
    date: string;
    starts: string;
    ends: string;
    location: string;
    meetingUrl: string;
} {
    if (interview === null) {
        return { date: '', starts: '', ends: '', location: '', meetingUrl: '' };
    }

    return {
        date: interview.date,
        starts: interview.starts,
        ends: interview.ends,
        location: interview.location ?? '',
        meetingUrl: interview.meetingUrl ?? '',
    };
}

/**
 * The interview «Cambiar fecha» moves: the next one still to come that nobody scored yet, while the application is in
 * the process (the server refuses the rest).
 */
export function nextInterview(
    interviews: ProfileInterview[],
    scheduling: ProfileScheduling | null,
): ProfileInterview | null {
    return scheduling === null
        ? null
        : (interviews.find(
              (interview) =>
                  interview.upcoming &&
                  interview.interviewers.every(
                      (person) => person.status === 'pending',
                  ),
          ) ?? null);
}
