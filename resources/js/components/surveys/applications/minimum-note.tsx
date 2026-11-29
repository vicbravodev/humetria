import { Lock } from 'lucide-react';
import { hidesSmallGroups, NO_GROUP_MINIMUM } from '@/lib/group-minimum';

/** What an anonymous application will hide: the groups under its minimum, and the floors of the index and the texts. */
export default function MinimumNote({
    minGroup,
    minRecommend,
    minComments,
}: {
    minGroup: number;
    minRecommend: number;
    minComments: number;
}) {
    return (
        <div className="flex items-start gap-3 rounded-xl bg-muted px-5 py-3.5">
            <Lock aria-hidden className="mt-0.5 size-5 shrink-0 text-primary" />
            <p className="text-meta">
                {hidesSmallGroups(minGroup) ? (
                    <>
                        <strong className="font-semibold">
                            Mínimo de {minGroup} por grupo.
                        </strong>{' '}
                        Un grupo con menos de {minGroup} respuestas no se
                        muestra; el índice de recomendación se calcula desde{' '}
                        {minRecommend} y los textos se leen desde {minComments}.
                        Si esperas a menos personas, verás solo lo que esos
                        pisos permiten.
                    </>
                ) : (
                    <>
                        {NO_GROUP_MINIMUM} El índice de recomendación se calcula
                        desde {minRecommend} y los textos se leen desde{' '}
                        {minComments}.
                    </>
                )}
            </p>
        </div>
    );
}
