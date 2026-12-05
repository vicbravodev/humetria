import ActaLink from '@/components/telework/acta-link';
import { Badge } from '@/components/ui/badge';
import { describeDate } from '@/lib/calendar-date';
import type { AckCommitteeMember } from '@/types';

/** The Comisión members who also confirm the risk information; they do it themselves, in this panel. */
export default function AckCommittee({
    members,
}: {
    members: AckCommitteeMember[];
}) {
    if (members.length === 0) {
        return null;
    }

    return (
        <section aria-labelledby="ack-committee" className="grid gap-3">
            <h2 id="ack-committee" className="text-h3">
                Comisión de seguridad e higiene
            </h2>
            <ul className="flex flex-col divide-y rounded-lg border bg-card">
                {members.map((member) => (
                    <li
                        key={member.name}
                        className="flex items-center justify-between gap-3 px-4 py-3"
                    >
                        <span className="font-medium">{member.name}</span>
                        <div className="flex flex-col items-end gap-1">
                            <Badge
                                variant={
                                    member.status === 'acknowledged'
                                        ? 'success'
                                        : 'warning'
                                }
                            >
                                {member.status === 'acknowledged'
                                    ? `${member.channelLabel ?? 'Confirmó'} · ${describeDate(member.acknowledgedOn ?? '') ?? ''}`
                                    : 'Pendiente'}
                            </Badge>
                            <ActaLink url={member.actaUrl} />
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}
