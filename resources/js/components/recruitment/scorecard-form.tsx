import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import OptionRows from '@/components/humetria/option-rows';
import PillChoice from '@/components/humetria/pill-choice';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { RECOMMENDATIONS, scaleOf } from '@/lib/recruitment/scorecard';
import type { Recommendation } from '@/lib/recruitment/scorecard';
import type { ScorecardQuestion } from '@/types';

/**
 * The fields of a scorecard, for the sheet of the panel («tú») and the page of the portal («usted», Task 18), which bring
 * their own form and button: each question of the kit with its four levels and their anchors, the recommendation with no
 * middle point, and the notes for RH. It submits `scores[{question}]`, `recommendation` and `notes`.
 */
export default function ScorecardForm({
    questions,
    errors,
    formal,
}: {
    questions: ScorecardQuestion[];
    errors: Partial<Record<string, string>>;
    formal: boolean;
}) {
    const [scores, setScores] = useState<Record<string, string>>({});
    const [recommendation, setRecommendation] = useState<Recommendation | null>(
        null,
    );

    return (
        <div className="grid gap-6">
            {questions.map((question) => (
                <div key={question.id} className="grid gap-2">
                    <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                        {question.criterion}
                    </p>
                    <OptionRows
                        name={`scores[${question.id}]`}
                        legend={question.text}
                        shown
                        multiple={false}
                        columns={1}
                        options={scaleOf(question.anchors)}
                        value={scores[question.id] ?? null}
                        onChange={(value) =>
                            typeof value === 'string' &&
                            setScores({ ...scores, [question.id]: value })
                        }
                    />
                    <InputError message={errors[`scores.${question.id}`]} />
                </div>
            ))}
            <div className="grid gap-2">
                <PillChoice
                    name="recommendation"
                    legend={
                        formal
                            ? '¿Lo recomienda para el puesto?'
                            : '¿Lo recomiendas para el puesto?'
                    }
                    options={RECOMMENDATIONS}
                    value={recommendation}
                    onChange={setRecommendation}
                />
                <InputError message={errors['recommendation']} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="scorecard-notes">
                    Notas para Recursos Humanos
                </Label>
                <Textarea id="scorecard-notes" name="notes" rows={3} />
                <InputError message={errors['notes']} />
            </div>
        </div>
    );
}
