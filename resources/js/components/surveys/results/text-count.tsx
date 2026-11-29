import type { SurveyQuestionResult } from '@/types';

/** An open question: how many texts it has. */
export default function TextCount({
    result,
    floor,
}: {
    result: SurveyQuestionResult;
    floor: number;
}) {
    return (
        <p className="text-sm text-muted-foreground">
            {result.textCount ?? 0} comentarios. Se leen desde {floor}.
        </p>
    );
}
