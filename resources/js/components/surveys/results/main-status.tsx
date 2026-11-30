import { Badge } from '@/components/ui/badge';
import { signed } from '@/lib/surveys/results-text';
import type { SurveyMainIndicator } from '@/types';

/** Under the main figure: whether it met its goal and how much it moved against what it is compared with. */
export default function MainStatus({
    main,
    against,
}: {
    main: SurveyMainIndicator;
    against: string;
}) {
    if (main.status === null && main.delta === null) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-center gap-2 text-sm">
            {main.status !== null && (
                <Badge
                    variant={main.status === 'met' ? 'success' : 'warning'}
                    className="h-auto max-w-full text-left whitespace-normal"
                >
                    {main.status === 'met'
                        ? 'Meta alcanzada'
                        : 'Por debajo de la meta'}
                </Badge>
            )}
            {main.delta !== null && (
                <span className="text-muted-foreground tabular-nums">
                    {signed(main.delta)} contra {against}
                </span>
            )}
        </div>
    );
}
