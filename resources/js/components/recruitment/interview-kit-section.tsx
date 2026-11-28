import { useState } from 'react';
import InterviewKitSheet from '@/components/recruitment/interview-kit-sheet';
import VacancySection from '@/components/recruitment/vacancy-section';
import { Button } from '@/components/ui/button';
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
}: {
    vacancyId: string;
    kits: InterviewKitStage[];
    criteria: VacancyCriterion[];
    defaultAnchors: string[];
}) {
    const [editing, setEditing] = useState<InterviewKitStage | null>(null);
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
                                    {kit.questions.length === 0
                                        ? 'Sin preguntas'
                                        : kit.questions.length === 1
                                          ? '1 pregunta'
                                          : `${kit.questions.length} preguntas`}
                                </span>
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                aria-label={`Editar el kit de ${kit.stage}`}
                                onClick={() => setEditing(kit)}
                            >
                                {kit.questions.length === 0
                                    ? 'Armar kit'
                                    : 'Editar kit'}
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
            <InterviewKitSheet
                vacancyId={vacancyId}
                kit={editing}
                criteria={saved}
                defaultAnchors={defaultAnchors}
                onClose={() => setEditing(null)}
            />
        </VacancySection>
    );
}
