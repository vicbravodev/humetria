import { usePage } from '@inertiajs/react';
import BadgeIssuedDialog from '@/components/attendance/badge-issued-dialog';
import PersonBadgeActions from '@/components/attendance/person-badge-actions';
import Notice from '@/components/humetria/notice';
import { badgeLines } from '@/lib/attendance/person-badge';
import type { AttendancePersonProps } from '@/types';

/**
 * The badge for the center's tablet in «Cómo marca» (criterio 5.5): since when the person has one, whether they chose their PIN
 * and its lock; for whoever manages the registro, while the person works there, what to do with it. A badge just issued opens
 * its dialog to print it, once.
 */
export default function PersonBadge({
    props,
}: {
    props: Pick<AttendancePersonProps, 'person' | 'badge' | 'canManage'>;
}) {
    const { badge: issued, badgeQr } = usePage().flash;
    const { person, badge } = props;
    const lines = badge === null ? null : badgeLines(badge);
    // A person who left gets no badge (IssueBadge): nothing to do with theirs.
    const manages = props.canManage && person.active;

    return (
        <div className="flex flex-col gap-3 border-t pt-4">
            <h3 className="text-sm font-semibold">Tableta del centro</h3>
            {lines === null ? (
                <p className="text-sm text-muted-foreground">
                    Sin gafete para la tableta del centro.
                    {manages &&
                        ' Si no usa teléfono, emítele uno: marca con él y un PIN que elige en la tableta.'}
                </p>
            ) : (
                <p className="flex flex-col text-sm text-muted-foreground">
                    <span>{lines.since}</span>
                    <span>{lines.pin}</span>
                </p>
            )}
            {lines?.lock != null && (
                <Notice tone="warning">{lines.lock}</Notice>
            )}
            {manages && <PersonBadgeActions person={person} badge={badge} />}
            {issued !== undefined && badgeQr !== undefined && (
                <BadgeIssuedDialog
                    key={issued.code}
                    code={issued.code}
                    qr={badgeQr}
                    name={issued.name}
                    center={person.center}
                />
            )}
        </div>
    );
}
