import AiAssessButton from '@/components/recruitment/ai-assess-button';
import CandidateProfileSection from '@/components/recruitment/candidate-profile-section';
import CandidateProfileAiCriteria from '@/components/recruitment/candidate-profile-ai-criteria';
import { aiBreakdown } from '@/lib/recruitment/candidate';
import type { ProfileAi, ProfileAiAssess, ProfilePrivacy } from '@/types';

/**
 * What the AI read of the CV against each requirement, with its quote and «Cumple N de M»: a starting point, the decision
 * is the interviewer's. Someone who opposed is never assessed. RH asks for it («Evaluar con IA», «Evaluar de nuevo»);
 * when it may not run, the section says why.
 */
export default function CandidateProfileAi({
    ai,
    privacy,
    assess,
    applicationId,
}: {
    ai: ProfileAi | null;
    privacy: ProfilePrivacy['ai'];
    /** Whether the AI may assess the application in focus, or why not; null without one. */
    assess: ProfileAiAssess | null;
    applicationId: string | null;
}) {
    const button = (again: boolean) =>
        assess !== null &&
        applicationId !== null && (
            <AiAssessButton
                applicationId={applicationId}
                state={assess}
                again={again}
            />
        );

    if (privacy === 'opposed') {
        return (
            <CandidateProfileSection id="ai" title="Evaluación de la IA">
                <p className="text-sm">
                    Se opuso a la evaluación con IA: su CV no se evalúa.
                </p>
            </CandidateProfileSection>
        );
    }

    // With the AI off there is nothing to decide with: the page says so in one line at its foot.
    if (ai === null && assess === 'off') {
        return null;
    }

    if (ai === null) {
        return (
            assess !== null && (
                <CandidateProfileSection id="ai" title="Evaluación de la IA">
                    <p className="max-w-[620px] text-sm text-muted-foreground">
                        La IA lee el CV sin nombre, foto, edad, sexo ni datos de
                        contacto contra cada criterio de la vacante, con una
                        cita textual. No mueve ni rechaza postulaciones.
                    </p>
                    {button(false)}
                </CandidateProfileSection>
            )
        );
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
            <CandidateProfileAiCriteria criteria={ai.criteria} />
            <p className="max-w-[620px] text-sm text-muted-foreground">
                La IA leyó el CV sin nombre, foto, edad, sexo ni datos de
                contacto, y no mueve ni rechaza postulaciones. «Cumple» cuenta
                solo lo que cumple: un parcial no suma.
            </p>
            {button(true)}
        </section>
    );
}
