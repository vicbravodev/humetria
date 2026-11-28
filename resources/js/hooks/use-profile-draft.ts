import { useState } from 'react';
import { applyFinding } from '@/lib/recruitment/vacancy-findings';
import type {
    FindingAction,
    ProfileFields,
} from '@/lib/recruitment/vacancy-findings';
import type { VacancyCriterion, VacancyCriterionDraft } from '@/types';

/**
 * The description and the criteria of the vacancy as the editor holds them, one level above their fields, so a finding of
 * «Analizar vacante» (or a draft of the ad) can change them. It changes the form only: RH saves as usual.
 */
export function useProfileDraft(
    description: string,
    criteria: VacancyCriterion[],
): ProfileFields & { act: (action: FindingAction) => void } {
    const [text, setDescription] = useState(description);
    const [rows, setCriteria] = useState<VacancyCriterionDraft[]>(() =>
        criteria.map((criterion, key) => ({ ...criterion, key })),
    );
    const draft = { description: text, criteria: rows };

    const act = (action: FindingAction) => {
        const next = applyFinding(draft, action);
        setDescription(next.description);
        setCriteria(next.criteria);
    };

    return { draft, setDescription, setCriteria, act };
}
