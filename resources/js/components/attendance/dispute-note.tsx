import type { OverviewDispute } from '@/types';

/**
 * What the person disputed, in their words, and RH's answer once it was resolved. A viewer reads only that the week was
 * disputed: the reason and the note never reach them.
 */
export default function DisputeNote({ dispute }: { dispute: OverviewDispute }) {
    return (
        <div className="flex basis-full flex-col gap-1 text-sm">
            {dispute.reason === null ? (
                <p className="text-muted-foreground">Objetó la semana.</p>
            ) : (
                <p className="text-pretty">
                    <span className="text-muted-foreground">Objetó: </span>“
                    {dispute.reason}”
                </p>
            )}
            {dispute.resolution !== null && (
                <p className="text-pretty text-muted-foreground">
                    Resuelta por RH: {dispute.resolution}
                </p>
            )}
        </div>
    );
}
