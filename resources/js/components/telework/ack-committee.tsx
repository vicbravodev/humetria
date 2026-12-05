import AckConfirmed from '@/components/telework/ack-confirmed';
import { Badge } from '@/components/ui/badge';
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
                        <span className="min-w-0 font-medium">
                            {member.name}
                        </span>
                        {member.status === 'acknowledged' ? (
                            <AckConfirmed
                                label={member.channelLabel}
                                on={member.acknowledgedOn}
                                actaUrl={member.actaUrl}
                            />
                        ) : (
                            <Badge variant="warning">Pendiente</Badge>
                        )}
                    </li>
                ))}
            </ul>
        </section>
    );
}
