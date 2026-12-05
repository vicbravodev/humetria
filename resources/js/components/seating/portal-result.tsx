import PortalHeading from '@/components/seating/portal-heading';
import RiskLevel from '@/components/humetria/risk-level';
import { shortDate } from '@/lib/calendar-date';
import type { PortalAcknowledgment as Pending } from '@/types';

/** The result of the person's assessment as they read it before acknowledging it: when, the level big, and the measures. */
export default function PortalResult({ pending }: { pending: Pending }) {
    return (
        <>
            <PortalHeading
                eyebrow="Ley Silla"
                title="Resultado de su evaluación"
            >
                La Comisión de Seguridad e Higiene evaluó su trabajo de pie
                {pending.signedOn !== null &&
                    ` el ${shortDate(pending.signedOn)}`}
                .
            </PortalHeading>
            {pending.level !== null && pending.levelLabel !== null && (
                <section className="flex flex-col gap-2.5 card p-6">
                    <h2 className="text-base font-medium text-muted-foreground">
                        Su nivel de riesgo
                    </h2>
                    <RiskLevel
                        level={pending.level}
                        label={pending.levelLabel}
                        size="lg"
                    />
                </section>
            )}
            <section className="flex flex-col gap-2">
                <h2 className="text-base font-medium text-muted-foreground">
                    Medidas para cuidarle
                </h2>
                <div className="card p-6">
                    {pending.measures.length === 0 ? (
                        <p className="text-muted-foreground">
                            Su empresa le dirá qué medidas toma para cuidarle.
                        </p>
                    ) : (
                        <ul className="list-disc pl-5">
                            {pending.measures.map((measure) => (
                                <li key={measure}>{measure}</li>
                            ))}
                        </ul>
                    )}
                </div>
            </section>
        </>
    );
}
