import { Badge } from '@/components/ui/badge';
import { averageText, recommendationTag } from '@/lib/recruitment/candidate';
import type { ProfileScorecard } from '@/types';

/** The scorecards the boss may read once theirs went: who, at which stage, the call and the average; notes only their own. */
export default function HiringScorecards({
    scorecards,
}: {
    scorecards: ProfileScorecard[];
}) {
    if (scorecards.length === 0) {
        return null;
    }

    return (
        <section
            aria-labelledby="hiring-scorecards"
            className="flex flex-col gap-3"
        >
            <h2 id="hiring-scorecards" className="text-xl font-semibold">
                Las evaluaciones
            </h2>
            <ul className="flex flex-col gap-3">
                {scorecards.map((card) => {
                    const tag = recommendationTag(card.recommendation);

                    return (
                        <li
                            key={`${card.who}-${card.stage}`}
                            className="flex flex-col gap-1.5 card p-4"
                        >
                            <span className="flex flex-wrap items-center justify-between gap-2">
                                <span className="font-semibold">
                                    {card.who}
                                </span>
                                <Badge variant={tag.variant}>{tag.label}</Badge>
                            </span>
                            <span className="text-muted-foreground">
                                {card.stage} · promedio{' '}
                                {averageText(card.average)}
                            </span>
                            {card.notes !== null && (
                                <p className="mt-1">{card.notes}</p>
                            )}
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}
