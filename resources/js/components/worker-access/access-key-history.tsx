import { ChevronRight } from 'lucide-react';
import {
    keyUse,
    previousKeys,
    revokedReasonText,
} from '@/lib/worker-access/access';
import type { AccessKey } from '@/types';

/**
 * The keys a person had before, folded: how many, and on opening each with when and why it stopped working. Only the last
 * ones come from the server; `older` counts the rest.
 */
export default function AccessKeyHistory({
    revoked,
    older,
}: {
    revoked: AccessKey[];
    older: number;
}) {
    if (revoked.length === 0) {
        return null;
    }

    return (
        <details className="group text-caption text-muted-foreground">
            <summary className="flex min-h-11 cursor-pointer list-none items-center gap-1 [&::-webkit-details-marker]:hidden">
                <ChevronRight
                    aria-hidden
                    className="size-4 transition-transform group-open:rotate-90"
                />
                {previousKeys(revoked.length + older)}
            </summary>
            <ul className="flex flex-col gap-2 pl-5">
                {revoked.map((key) => (
                    <li key={key.id} className="flex flex-col">
                        <span className="text-sm text-foreground">
                            {key.label}
                        </span>
                        <span>{keyUse(key)}</span>
                        <span>{revokedReasonText(key.revokedReason)}</span>
                    </li>
                ))}
                {older > 0 && <li>y {older} más antiguas</li>}
            </ul>
        </details>
    );
}
