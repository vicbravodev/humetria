import ExtraCenterChips from '@/components/attendance/extra-center-chips';
import PersonCentersSheet from '@/components/attendance/person-centers-sheet';
import { extraCentersCaption } from '@/lib/attendance/person-centers';
import type { AttendancePersonProps } from '@/types';

/**
 * «También marca en» of a person (criterio 4.2): the centers RH enabled besides their own, in the order chosen. Whoever
 * manages attendance changes them; whoever only reads sees them.
 */
export default function PersonAlsoMarksIn({
    props,
}: {
    props: Pick<AttendancePersonProps, 'person' | 'alsoMarksIn' | 'canManage'>;
}) {
    const { person, alsoMarksIn } = props;

    return (
        <section
            aria-labelledby="also-marks-in"
            className="flex flex-col gap-4 card p-6"
        >
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="flex flex-col gap-1">
                    <h2 id="also-marks-in" className="text-h3">
                        También marca en
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {extraCentersCaption(
                            alsoMarksIn.centers,
                            person.center,
                        )}{' '}
                        Ahí valen el QR, las zonas y las reglas de ese centro, y
                        su semana se cuenta a la hora de {person.center}.
                    </p>
                </div>
                {props.canManage && (
                    <PersonCentersSheet
                        person={person}
                        center={person.center}
                        base={alsoMarksIn.base}
                        current={alsoMarksIn.centers}
                    />
                )}
            </div>
            {alsoMarksIn.centers.length > 0 && (
                <ExtraCenterChips centers={alsoMarksIn.centers} />
            )}
        </section>
    );
}
