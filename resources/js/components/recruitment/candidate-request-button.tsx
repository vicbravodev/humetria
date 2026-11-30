import { Button } from '@/components/ui/button';
import { filedLine } from '@/lib/recruitment/candidate-requests';
import type { DataRequestKind } from '@/types';

/** One ARCO right on the personal link: its button, or, while the request is on its way, what became of it. */
export default function CandidateRequestButton({
    kind,
    filed,
    disabled,
    onClick,
    children,
}: {
    kind: DataRequestKind;
    filed: { receivedOn: string; dueOn: string } | null;
    disabled: boolean;
    onClick: () => void;
    children: string;
}) {
    if (filed !== null) {
        return (
            <p role="status" className="text-base text-muted-foreground">
                {filedLine(kind, filed)}
            </p>
        );
    }

    return (
        <Button
            variant="outline"
            className={`h-12 w-full text-base${kind === 'cancellation' ? ' text-destructive' : ''}`}
            disabled={disabled}
            onClick={onClick}
        >
            {children}
        </Button>
    );
}
