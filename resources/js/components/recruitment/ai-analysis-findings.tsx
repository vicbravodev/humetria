import { useState } from 'react';
import AiFindingNotice from '@/components/recruitment/ai-finding-notice';
import type {
    FindingAction,
    ProfileDraft,
} from '@/lib/recruitment/vacancy-findings';
import type { VacancyAnalysis } from '@/types';

/**
 * «Lo que encontró el análisis»: each phrase of the vacancy the AI flagged, with its reason, and each gap, as a Notice with
 * its action. A phrase RH already changed is no longer listed, nor one just acted on, until RH saves. It is a starting
 * point: RH decides what to change.
 */
export default function AiAnalysisFindings({
    analysis,
    draft,
    onAct,
}: {
    analysis: VacancyAnalysis;
    draft: ProfileDraft;
    onAct: (action: FindingAction) => void;
}) {
    const [acted, setActed] = useState<number[]>([]);
    const open = analysis.findings.flatMap((finding, index) =>
        finding.addressed || acted.includes(index) ? [] : [{ finding, index }],
    );
    const addressed = analysis.findings.filter(
        (finding) => finding.addressed,
    ).length;

    return (
        <section aria-labelledby="ai-analysis" className="flex flex-col gap-3">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2
                    id="ai-analysis"
                    className="text-xl leading-7 font-semibold"
                >
                    Lo que encontró el análisis
                </h2>
                <span className="text-sm text-muted-foreground">
                    {analysis.analyzedAt} · Punto de partida: tú decides qué
                    cambiar.
                </span>
            </div>
            {open.length === 0 && acted.length === 0 && (
                <p className="text-sm text-muted-foreground">
                    {addressed === 0
                        ? 'El análisis no encontró nada que revisar en lo guardado.'
                        : 'Ya atendiste lo que encontró el análisis.'}
                </p>
            )}
            {open.map(({ finding, index }) => (
                <AiFindingNotice
                    key={index}
                    finding={finding}
                    draft={draft}
                    onAct={(action) => {
                        onAct(action);
                        setActed([...acted, index]);
                    }}
                />
            ))}
            {acted.length > 0 && (
                <p role="status" className="text-sm text-muted-foreground">
                    Hiciste los cambios en el formulario: guárdalos para que
                    cuenten.
                </p>
            )}
            {open.length > 0 && addressed > 0 && (
                <p className="text-sm text-muted-foreground">
                    {addressed === 1
                        ? '1 frase marcada ya no está en la vacante.'
                        : `${addressed} frases marcadas ya no están en la vacante.`}
                </p>
            )}
        </section>
    );
}
