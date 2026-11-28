import type { HiringCandidate } from '@/types';

/** What the candidate answered to the questions of the vacancy, in their order. */
export default function HiringCandidateAnswers({
    answers,
}: {
    answers: HiringCandidate['answers'];
}) {
    if (answers.length === 0) {
        return null;
    }

    return (
        <section
            aria-labelledby="hiring-answers"
            className="flex flex-col gap-3 card p-4"
        >
            <h2 id="hiring-answers" className="text-lg font-semibold">
                Sus respuestas
            </h2>
            <dl className="flex flex-col gap-3">
                {answers.map((answer) => (
                    <div
                        key={answer.question}
                        className="flex flex-col gap-0.5"
                    >
                        <dt className="text-muted-foreground">
                            {answer.question}
                        </dt>
                        <dd className="font-medium">{answer.answer}</dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}
