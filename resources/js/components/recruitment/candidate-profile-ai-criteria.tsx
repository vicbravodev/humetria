import { Badge } from '@/components/ui/badge';
import { verdictTag } from '@/lib/recruitment/candidate';
import type { ProfileAi } from '@/types';

/** Each criterion as the AI read it: its verdict and the literal quote of the CV that backs it, or that the CV does not say. */
export default function CandidateProfileAiCriteria({
    criteria,
}: {
    criteria: ProfileAi['criteria'];
}) {
    return (
        <ul className="flex flex-col">
            {criteria.map((criterion) => {
                const tag = verdictTag(criterion.verdict);

                return (
                    <li
                        key={criterion.text}
                        className="grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-1 border-t py-3.5"
                    >
                        <span className="font-medium">{criterion.text}</span>
                        <Badge variant={tag.variant}>{tag.label}</Badge>
                        <span className="col-span-2 text-sm text-muted-foreground">
                            {criterion.kind === 'required'
                                ? 'Indispensable'
                                : 'Deseable'}{' '}
                            ·{' '}
                            {criterion.quote === null
                                ? 'El CV no lo menciona.'
                                : `«${criterion.quote}»`}
                        </span>
                    </li>
                );
            })}
        </ul>
    );
}
