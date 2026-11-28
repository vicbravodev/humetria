import type { ProfileInterview, ProfileScheduling } from '@/types';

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
