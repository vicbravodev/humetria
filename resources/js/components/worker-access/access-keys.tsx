import AccessKeyHistory from '@/components/worker-access/access-key-history';
import AccessKeyItem from '@/components/worker-access/access-key-item';
import { nextForPerson } from '@/lib/worker-access/access';
import type { AccessPerson } from '@/types';

/** A person's keys: the ones in use, or what comes next while they have none, and the ones before them, folded. */
export default function AccessKeys({
    person,
    canManage,
}: {
    person: AccessPerson;
    canManage: boolean;
}) {
    const active = person.keys.filter((key) => key.revokedAt === null);

    return (
        <div className="flex flex-col gap-2">
            {active.length === 0 ? (
                <span className="text-sm text-muted-foreground">
                    {nextForPerson(person)}
                </span>
            ) : (
                <ul className="flex flex-col gap-3">
                    {active.map((key) => (
                        <AccessKeyItem
                            key={key.id}
                            accessKey={key}
                            owner={person.name}
                            canManage={canManage}
                        />
                    ))}
                </ul>
            )}
            <AccessKeyHistory
                revoked={person.keys.filter((key) => key.revokedAt !== null)}
                older={person.olderKeys}
            />
        </div>
    );
}
