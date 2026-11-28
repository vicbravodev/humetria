import Notice from '@/components/humetria/notice';
import type { VacancyAnalysis } from '@/types';

/**
 * «Lo que encontró el análisis»: each phrase of the vacancy the AI flagged, with its reason, and each gap, as a Notice. A
 * phrase RH already changed is no longer listed. It is a starting point: RH decides what to change.
 */
export default function AiAnalysisFindings({
    analysis,
}: {
    analysis: VacancyAnalysis;
}) {
    const open = analysis.findings.filter((finding) => !finding.addressed);
    const addressed = analysis.findings.length - open.length;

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
            {open.length === 0 && (
                <p className="text-sm text-muted-foreground">
                    {addressed === 0
                        ? 'El análisis no encontró nada que revisar en lo guardado.'
                        : 'Ya atendiste lo que encontró el análisis.'}
                </p>
            )}
            {open.map((finding) => (
                <Notice key={`${finding.phrase ?? ''}${finding.message}`}>
                    {finding.phrase !== null && (
                        <>
                            <strong>«{finding.phrase}»</strong>{' '}
                        </>
                    )}
                    {finding.message}
                </Notice>
            ))}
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
