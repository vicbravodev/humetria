import { Form } from '@inertiajs/react';
import ScorecardForm from '@/components/recruitment/scorecard-form';
import { EVALUATION_FORM } from '@/lib/recruitment/hiring';
import { store } from '@/routes/portal/hiring/scorecards';
import type { ProfileEvaluation } from '@/types';

/** «Su evaluación»: the kit of the interview, the call and the notes for RH, sent once. */
export default function HiringEvaluation({
    slug,
    evaluation,
}: {
    slug: string;
    evaluation: ProfileEvaluation;
}) {
    return (
        <section
            aria-labelledby="hiring-evaluation"
            className="flex flex-col gap-5"
        >
            <div className="flex flex-col gap-1">
                <h2
                    id="hiring-evaluation"
                    className="text-[22px] leading-7 font-semibold"
                >
                    Su evaluación
                </h2>
                <p className="text-muted-foreground">
                    {evaluation.title}. Califique lo que vio en la entrevista.
                    Verá las evaluaciones de los demás cuando mande la suya; ya
                    enviada, no se cambia.
                </p>
            </div>
            <Form
                id={EVALUATION_FORM}
                {...store.form({
                    tenant: slug,
                    interview: evaluation.interviewId,
                })}
                options={{ preserveScroll: true }}
            >
                {({ errors }) => (
                    <>
                        <ScorecardForm
                            questions={evaluation.questions}
                            errors={errors}
                            formal
                        />
                        <p className="mt-2 text-sm text-muted-foreground">
                            El candidato no ve sus notas. Escriba sobre el
                            trabajo, no sobre la persona.
                        </p>
                    </>
                )}
            </Form>
        </section>
    );
}
