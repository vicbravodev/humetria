import type { Dispatch, SetStateAction } from 'react';
import type { VacancyCriterionDraft, VacancyFinding } from '@/types';

/** What the editor holds of the profile that a finding of «Analizar vacante» can change. */
export type ProfileDraft = {
    description: string;
    criteria: VacancyCriterionDraft[];
};

/** The draft with what changes it, as the editor hands it to its fields (useProfileDraft). */
export type ProfileFields = {
    draft: ProfileDraft;
    setDescription: (text: string) => void;
    setCriteria: Dispatch<SetStateAction<VacancyCriterionDraft[]>>;
};

/** The action a finding offers, as the approved design names it. It only changes the form: RH saves. */
export type FindingAction =
    | {
          kind: 'remove-phrase';
          label: 'Quitar la frase';
          /** The description, or the key of the criterion that holds the phrase. */
          target: 'description' | number;
          phrase: string;
      }
    | {
          kind: 'rewrite';
          label: 'Reescribir criterio';
          key: number;
          text: string;
      }
    | { kind: 'remove-criterion'; label: 'Quitar criterio'; key: number };

/** The phrase as written, whole words only, whatever its case and the blanks between its words. */
function phrasePattern(phrase: string): RegExp {
    const words = phrase
        .trim()
        .split(/\s+/u)
        .map((word) => word.replace(/[.*+?^${}()|[\]\\]/gu, '\\$&'));

    return new RegExp(
        `(?<![\\p{L}\\p{N}])${words.join('\\s+')}(?![\\p{L}\\p{N}])`,
        'giu',
    );
}

function holds(text: string, phrase: string): boolean {
    return phrase.trim() !== '' && phrasePattern(phrase).test(text);
}

/** The text without the phrase, with the blanks it leaves tidied up. */
export function withoutPhrase(text: string, phrase: string): string {
    return text
        .replace(phrasePattern(phrase), '')
        .replace(/[ \t]{2,}/gu, ' ')
        .replace(/[ \t]+([.,;:])/gu, '$1')
        .replace(/([,;:])(?:\s*[,;:])+/gu, '$1')
        .replace(/^[\s,;:]+/u, '')
        .trim();
}

/** What a finding offers on the form as it is now; nothing once its phrase or criterion is gone, or for a plain gap. */
export function findingAction(
    finding: VacancyFinding,
    draft: ProfileDraft,
): FindingAction | null {
    if (finding.addressed) {
        return null;
    }

    const criterion = draft.criteria.find(
        (row) => row.id !== null && row.id === finding.criterionId,
    );

    if (criterion !== undefined && finding.suggestion !== null) {
        return {
            kind: 'rewrite',
            label: 'Reescribir criterio',
            key: criterion.key,
            text: finding.suggestion,
        };
    }

    const phrase = finding.phrase;

    if (phrase !== null) {
        const holder = draft.criteria.find((row) => holds(row.text, phrase));
        const target = holds(draft.description, phrase)
            ? 'description'
            : holder?.key;

        return target === undefined
            ? null
            : {
                  kind: 'remove-phrase',
                  label: 'Quitar la frase',
                  target,
                  phrase,
              };
    }

    return criterion === undefined
        ? null
        : {
              kind: 'remove-criterion',
              label: 'Quitar criterio',
              key: criterion.key,
          };
}

/** The form after the action; a criterion left without text by removing its phrase goes too. */
export function applyFinding(
    draft: ProfileDraft,
    action: FindingAction,
): ProfileDraft {
    switch (action.kind) {
        case 'rewrite':
            return {
                ...draft,
                criteria: draft.criteria.map((row) =>
                    row.key === action.key
                        ? { ...row, text: action.text }
                        : row,
                ),
            };
        case 'remove-criterion':
            return {
                ...draft,
                criteria: draft.criteria.filter(
                    (row) => row.key !== action.key,
                ),
            };
        case 'remove-phrase':
            return action.target === 'description'
                ? {
                      ...draft,
                      description: withoutPhrase(
                          draft.description,
                          action.phrase,
                      ),
                  }
                : {
                      ...draft,
                      criteria: draft.criteria
                          .map((row) =>
                              row.key === action.target
                                  ? {
                                        ...row,
                                        text: withoutPhrase(
                                            row.text,
                                            action.phrase,
                                        ),
                                    }
                                  : row,
                          )
                          .filter((row) => row.text !== ''),
                  };
    }
}
