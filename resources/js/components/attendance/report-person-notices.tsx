import { TriangleAlert } from 'lucide-react';
import { Badge } from '@/components/ui/badge';

/** What an inspector should notice about a person: the first two flags as chips and «+N» for the rest, in its title. */
export default function ReportPersonNotices({
    notices,
    inProgress,
}: {
    notices: string[];
    /** A day of theirs is still going: shown apart and neutral, since it is no warning. */
    inProgress: boolean;
}) {
    const [first, second, ...rest] = notices;

    if (first === undefined) {
        return inProgress ? (
            <Badge variant="secondary">En curso</Badge>
        ) : (
            <span className="text-muted-foreground">Sin avisos</span>
        );
    }

    // A notice is a sentence: a line with its sign that wraps whole (ReportDayNotes), never a pill that cuts it.
    return (
        <ul className="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-sm">
            {[first, second].map(
                (notice) =>
                    notice !== undefined && (
                        <li
                            key={notice}
                            className="flex items-start gap-1.5 text-destructive"
                        >
                            <TriangleAlert
                                aria-hidden
                                className="mt-0.5 size-4 shrink-0"
                            />
                            {notice}
                        </li>
                    ),
            )}
            {rest.length > 0 && (
                <li>
                    <Badge variant="secondary" title={rest.join(' · ')}>
                        +{rest.length}
                    </Badge>
                </li>
            )}
            {inProgress && (
                <li>
                    <Badge variant="secondary">En curso</Badge>
                </li>
            )}
        </ul>
    );
}
