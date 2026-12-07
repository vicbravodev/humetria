import PersonBadge from '@/components/attendance/person-badge';
import { agreementLine, phoneLine } from '@/lib/attendance/person-badge';
import type { AttendancePersonProps } from '@/types';

/**
 * How a person marks (their phone, their badge for the center's tablet) and whether they accepted the agreement in force, and
 * how: what they need before their next mark.
 */
export default function PersonMarkingFacts({
    props,
}: {
    props: Pick<
        AttendancePersonProps,
        | 'person'
        | 'device'
        | 'badge'
        | 'agreementVersion'
        | 'agreementWithBadge'
        | 'agreementActa'
        | 'canManage'
    >;
}) {
    return (
        <div className="grid items-start gap-4 md:grid-cols-2">
            <section className="flex flex-col gap-3 card p-6">
                <div className="flex flex-col gap-1">
                    <h2 className="text-card-title">Cómo marca</h2>
                    <p className="text-sm text-muted-foreground">
                        {phoneLine(props.device, props.badge)}
                    </p>
                </div>
                <PersonBadge props={props} />
            </section>
            <section className="flex flex-col gap-1 card p-6">
                <h2 className="text-card-title">Acuerdo del registro</h2>
                <p className="text-sm text-muted-foreground">
                    {agreementLine(
                        props.agreementVersion,
                        props.agreementWithBadge,
                    )}
                </p>
                {props.agreementActa !== null && (
                    <a
                        href={props.agreementActa.url}
                        className="inline-flex min-h-11 items-center text-sm font-medium break-words text-primary underline-offset-4 hover:underline"
                    >
                        {props.agreementActa.label}
                    </a>
                )}
            </section>
        </div>
    );
}
