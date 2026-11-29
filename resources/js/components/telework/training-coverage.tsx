import { ListChecks } from 'lucide-react';
import IconTile from '@/components/humetria/icon-tile';
import { Badge } from '@/components/ui/badge';
import type { TrainingChoice } from '@/types';

/** The 8.1 topics the chosen center has not covered in the last twelve months; without a center, how to see them. */
export default function TrainingCoverage({
    uncovered,
}: {
    uncovered: TrainingChoice[] | null;
}) {
    return (
        <section
            className="flex flex-col gap-3 card p-6"
            aria-labelledby="coverage-title"
        >
            <div className="flex items-center gap-3">
                <IconTile icon={ListChecks} />
                <div>
                    <h2 id="coverage-title" className="text-card-title">
                        Temas del 8.1 sin cubrir
                    </h2>
                    <p className="text-meta text-muted-foreground">
                        {uncovered === null
                            ? 'Elige un centro de trabajo para ver qué temas no se han cubierto en los últimos 12 meses.'
                            : uncovered.length === 0
                              ? 'Este centro cubrió todos los temas en los últimos 12 meses.'
                              : 'Ninguna capacitación de este centro los cubrió en los últimos 12 meses.'}
                    </p>
                </div>
            </div>
            {uncovered !== null && uncovered.length > 0 && (
                <ul
                    aria-label="Temas sin cubrir"
                    className="flex flex-wrap gap-2"
                >
                    {uncovered.map((topic) => (
                        <li key={topic.value} className="max-w-full">
                            {/* A long topic wraps inside the card on a phone: the pill grows in height (Badge.md). */}
                            <Badge
                                variant="warning"
                                className="h-auto min-h-[26px] max-w-full py-1 whitespace-normal"
                            >
                                {topic.label}
                            </Badge>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
