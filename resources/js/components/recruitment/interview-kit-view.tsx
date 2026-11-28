import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { scaleOf } from '@/lib/recruitment/scorecard';
import type { InterviewKitStage, VacancyCriterion } from '@/types';

/**
 * A kit fixed by a scorecard already sent, read-only: each question with the criterion it scores and its four levels, and
 * why it no longer changes.
 */
export default function InterviewKitView({
    kit,
    criteria,
    onClose,
}: {
    kit: InterviewKitStage | null;
    criteria: VacancyCriterion[];
    onClose: () => void;
}) {
    return (
        <Sheet open={kit !== null} onOpenChange={(open) => !open && onClose()}>
            <SheetContent className="w-full gap-0 overflow-y-auto bg-popover sm:inset-y-2 sm:right-2 sm:h-auto sm:max-w-[520px] sm:rounded-xl sm:border-0 sm:shadow-float">
                <SheetHeader className="gap-0.5 border-b px-6 pt-5 pb-4">
                    <SheetTitle className="text-lg leading-[26px]">
                        {kit === null
                            ? 'Kit de entrevista'
                            : `Kit de ${kit.stage}`}
                    </SheetTitle>
                    <SheetDescription>
                        Este kit ya tiene evaluaciones enviadas y no se puede
                        cambiar: quienes entrevistan en esta etapa califican las
                        mismas preguntas con las mismas anclas.
                    </SheetDescription>
                </SheetHeader>
                <ol className="grid gap-4 px-6 py-5">
                    {kit?.questions.map((question, index) => (
                        <li
                            key={question.id ?? index}
                            className="grid gap-2 rounded-[10px] border p-4"
                        >
                            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                {criteria.find(
                                    (criterion) =>
                                        criterion.id === question.criterionId,
                                )?.text ?? `Pregunta ${index + 1}`}
                            </p>
                            <p className="font-medium">{question.text}</p>
                            <ul className="grid gap-1 text-sm text-muted-foreground">
                                {scaleOf(question.anchors).map((level) => (
                                    <li key={level.value}>{level.label}</li>
                                ))}
                            </ul>
                        </li>
                    ))}
                </ol>
            </SheetContent>
        </Sheet>
    );
}
