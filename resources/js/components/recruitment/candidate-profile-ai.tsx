import CandidateProfileSection from '@/components/recruitment/candidate-profile-section';
import { Badge } from '@/components/ui/badge';
import { aiBreakdown, verdictTag } from '@/lib/recruitment/candidate';
import type { ProfileAi, ProfilePrivacy } from '@/types';

/**
 * What the AI read of the CV against each requirement, with its quote and «Cumple N de M»: a starting point, the decision
 * is the interviewer's. Someone who opposed is never assessed. Task 22 adds «Evaluar de nuevo».
 */
export default function CandidateProfileAi({
    ai,
    privacy,
}: {
    ai: ProfileAi | null;
    privacy: ProfilePrivacy['ai'];
}) {
    if (privacy === 'opposed') {
        return (
            <CandidateProfileSection id="ai" title="Evaluación de la IA">
                <p className="text-sm">
                    Se opuso a la evaluación con IA: su CV no se evalúa.
                </p>
            </CandidateProfileSection>
        );
    }

    if (ai === null) {
        return null;
    }

    const rest = aiBreakdown(ai);

    return (
        <section
            aria-labelledby="ai"
            className="flex min-w-0 flex-col gap-4 card p-5 md:p-6"
        >
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="flex flex-col gap-1">
                    <h2 id="ai" className="text-xl leading-7 font-semibold">
                        Evaluación de la IA
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {ai.when} · modelo {ai.model} · la pidió{' '}
                        {ai.requestedBy}
                    </p>
                </div>
                <div className="flex flex-col sm:items-end">
                    <span className="text-3xl leading-9 font-semibold tabular-nums">
                        Cumple {ai.met} de {ai.of}
                    </span>
                    {rest !== '' && (
                        <span className="text-sm text-muted-foreground">
                            {rest}
                        </span>
                    )}
                </div>
            </div>
            <p className="rounded-lg bg-accent px-4 py-3 font-medium">
                Punto de partida. La decisión es de quien entrevista.
            </p>
            <ul className="flex flex-col">
                {ai.criteria.map((criterion) => {
                    const tag = verdictTag(criterion.verdict);

                    return (
                        <li
                            key={criterion.text}
                            className="grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-1 border-t py-3.5"
                        >
                            <span className="font-medium">
                                {criterion.text}
                            </span>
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
            <p className="max-w-[620px] text-sm text-muted-foreground">
                La IA leyó el CV sin nombre, foto, edad, sexo ni datos de
                contacto, y no mueve ni rechaza postulaciones.
            </p>
        </section>
    );
}
