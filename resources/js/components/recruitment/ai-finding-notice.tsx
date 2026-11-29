import Notice from '@/components/humetria/notice';
import { Button } from '@/components/ui/button';
import { findingAction } from '@/lib/recruitment/vacancy-findings';
import type {
    FindingAction,
    ProfileDraft,
} from '@/lib/recruitment/vacancy-findings';
import type { VacancyFinding } from '@/types';

/**
 * One finding of «Analizar vacante» with the action of the approved design when the form still has what it is about:
 * «Quitar la frase», «Reescribir criterio» or «Quitar criterio». The action changes the form only; RH saves.
 */
export default function AiFindingNotice({
    finding,
    draft,
    onAct,
}: {
    finding: VacancyFinding;
    draft: ProfileDraft;
    onAct: (action: FindingAction) => void;
}) {
    const action = findingAction(finding, draft);

    return (
        <Notice
            action={
                action !== null && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => onAct(action)}
                    >
                        {action.label}
                    </Button>
                )
            }
        >
            {finding.phrase !== null && (
                <>
                    <strong>«{finding.phrase}»</strong>{' '}
                </>
            )}
            {finding.message}
        </Notice>
    );
}
