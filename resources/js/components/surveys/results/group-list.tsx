import ProtectedCell from '@/components/humetria/protected-cell';
import { groupFigure, groupsTitle } from '@/lib/surveys/results-text';
import type { SurveyQuestionResult } from '@/types';

/** A question under a cut: each group that may be shown with its figure; the rest, protected, never named nor counted. */
export default function GroupList({
    result,
    cut,
    recommendFloor,
}: {
    result: SurveyQuestionResult;
    /** The cut, as a noun: «área». */
    cut: string;
    recommendFloor: number;
}) {
    const groups = result.groups ?? [];

    return (
        <div className="flex flex-col gap-2 border-t pt-4">
            <h4 className="text-sm font-medium">
                {groupsTitle(result.type, cut)}
            </h4>
            <ul className="flex flex-col gap-2">
                {groups.map((group) => {
                    const figure = groupFigure(group.result, recommendFloor);

                    return (
                        <li
                            key={group.id}
                            className="flex items-baseline justify-between gap-4 text-sm"
                        >
                            <span className="min-w-0">
                                {group.name}{' '}
                                <span className="text-muted-foreground">
                                    · {group.result.base ?? 0} respuestas
                                </span>
                            </span>
                            <span className="text-right tabular-nums">
                                {figure.value !== null && (
                                    <strong className="font-semibold">
                                        {figure.value}
                                    </strong>
                                )}{' '}
                                <span className="text-muted-foreground">
                                    {figure.note}
                                </span>
                            </span>
                        </li>
                    );
                })}
                {result.hasHiddenGroups && (
                    <li className="flex items-baseline justify-between gap-4 text-sm">
                        <span className="text-muted-foreground">
                            {groups.length === 0
                                ? 'Todos los grupos'
                                : 'Otros grupos'}
                        </span>
                        <ProtectedCell className="shrink-0" />
                    </li>
                )}
            </ul>
        </div>
    );
}
