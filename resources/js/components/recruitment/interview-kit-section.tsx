import { useState } from 'react';
import InterviewKitSheet from '@/components/recruitment/interview-kit-sheet';
import InterviewKitView from '@/components/recruitment/interview-kit-view';
import VacancySection from '@/components/recruitment/vacancy-section';
import { Button } from '@/components/ui/button';
import { kitAction, kitLine } from '@/lib/recruitment/interviews';
import type { InterviewKitStage, VacancyCriterion } from '@/types';

/**
 * «Kits de entrevista»: each interview stage of the vacancy with how many questions its kit has, and the sheet to write
 * them. It saves apart from the rest of the editor, since each question points at a criterion already saved.
 */
export default function InterviewKitSection({
    vacancyId,
    kits,
    criteria,
    defaultAnchors,
    aiVacancyId,
}: {
    vacancyId: string;
    kits: InterviewKitStage[];
    criteria: VacancyCriterion[];
    defaultAnchors: string[];
    /** The vacancy whose criteria the AI may read to propose questions; null when it may not. */
    aiVacancyId: string | null;
}) {
    const [editing, setEditing] = useState<InterviewKitStage | null>(null);
    const [viewing, setViewing] = useState<InterviewKitStage | null>(null);
    const saved = criteria.flatMap((criterion) =>
        criterion.id === null
            ? []
            : [{ value: criterion.id, label: criterion.text }],
    );

    if (kits.length === 0) {
        return null;
    }

    return (
        <VacancySection
            id="vacancy-kits"
            title="Kits de entrevista"
            description="Lo que pregunta quien entrevista en cada etapa, cada pregunta ligada a un criterio del perfil. Se califica de 1 a 4, sin punto medio."
        >
            {saved.length === 0 ? (
                <p className="text-muted-foreground">
                    Guarda primero los criterios del perfil: cada pregunta del
                    kit evalúa uno.
                </p>
            ) : (
                <ul
                    aria-label="Kits de entrevista"
                    className="rounded-[10px] border"
                >
                    {kits.map((kit) => (
                        <li
                            key={kit.stageId}
                            className="flex items-center gap-3 border-b py-2.5 pr-2.5 pl-4 last:border-b-0"
                        >
                            <span className="flex min-w-0 flex-1 flex-col">
                                <span className="font-medium">{kit.stage}</span>
                                <span className="text-sm text-muted-foreground">
                                    {kitLine(kit)}
                                </span>
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                aria-label={`${kitAction(kit)} de ${kit.stage}`}
                                onClick={() =>
                                    kit.locked
                                        ? setViewing(kit)
                                        : setEditing(kit)
                                }
                            >
                                {kitAction(kit)}
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
            <InterviewKitView
                kit={viewing}
                criteria={criteria}
                onClose={() => setViewing(null)}
            />
            <InterviewKitSheet
                vacancyId={vacancyId}
                kit={editing}
                criteria={saved}
                defaultAnchors={defaultAnchors}
                aiVacancyId={aiVacancyId}
                onClose={() => setEditing(null)}
            />
        </VacancySection>
    );
}
