import ArcMeter from '@/components/humetria/arc-meter';
import type { SurveyMode } from '@/lib/survey-definition';
import { rosterNote } from '@/lib/surveys/application-text';

/** «Participación» of a roster: how many of the people invited answered; who, never when anonymous. */
export default function RosterParticipation({
    answered,
    invited,
    mode,
}: {
    answered: number;
    invited: number;
    mode: SurveyMode;
}) {
    const label = `${answered} de ${invited} contestaron`;

    return (
        <section
            className="flex flex-col gap-6 card p-5 sm:flex-row sm:items-center sm:gap-10 sm:p-6"
            aria-labelledby="participacion"
        >
            <div className="flex flex-col items-center gap-1 self-center">
                <ArcMeter
                    value={answered}
                    max={invited}
                    label={label}
                    showPercent
                />
                <p className="text-sm text-muted-foreground">{label}</p>
            </div>
            <div className="flex min-w-0 flex-1 flex-col gap-2">
                <h2 id="participacion" className="text-lg font-semibold">
                    Participación
                </h2>
                <p className="text-muted-foreground">{rosterNote(mode)}</p>
            </div>
        </section>
    );
}
