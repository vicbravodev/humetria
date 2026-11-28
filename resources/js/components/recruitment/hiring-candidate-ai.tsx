import { Badge } from '@/components/ui/badge';
import { verdictTag } from '@/lib/recruitment/candidate';
import type { HiringCandidate } from '@/types';

/** «Resumen de la IA», only when RH asked for one: the verdict by requirement, a starting point and never a decision. */
export default function HiringCandidateAi({
    ai,
}: {
    ai: HiringCandidate['ai'];
}) {
    if (ai === null) {
        return null;
    }

    return (
        <section
            aria-labelledby="hiring-ai"
            className="flex flex-col gap-2.5 card p-4"
        >
            <div className="flex items-baseline justify-between gap-3">
                <h2 id="hiring-ai" className="text-lg font-semibold">
                    Resumen de la IA
                </h2>
                <span className="font-semibold tabular-nums">
                    Cumple {ai.met} de {ai.of}
                </span>
            </div>
            <p className="rounded-lg bg-accent px-3 py-2.5 font-medium">
                Punto de partida. La decisión es de quien entrevista.
            </p>
            <ul>
                {ai.criteria.map((criterion) => {
                    const tag = verdictTag(criterion.verdict);

                    return (
                        <li
                            key={criterion.text}
                            className="flex items-center justify-between gap-3 border-t py-2"
                        >
                            <span>{criterion.text}</span>
                            <Badge variant={tag.variant}>{tag.label}</Badge>
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}
