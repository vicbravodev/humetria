import { Badge } from '@/components/ui/badge';
import type { ReviewCheck } from '@/lib/expenses/review';

/** What the automatic review says of a receipt, one badge and its sentence each; nothing when it says nothing. */
export default function ReviewChecks({ checks }: { checks: ReviewCheck[] }) {
    if (checks.length === 0) {
        return null;
    }

    return (
        <section
            aria-labelledby="review-checks"
            className="flex flex-col gap-2"
        >
            <h3
                id="review-checks"
                className="text-caption text-muted-foreground uppercase"
            >
                Revisión automática
            </h3>
            <ul className="flex flex-col gap-2">
                {checks.map((check) => (
                    <li key={check.label} className="flex items-start gap-2.5">
                        <Badge variant={check.tone} className="shrink-0">
                            {check.label}
                        </Badge>
                        <span className="text-meta">{check.text}</span>
                    </li>
                ))}
            </ul>
        </section>
    );
}
