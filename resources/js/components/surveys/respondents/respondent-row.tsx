import type { SurveyRespondent } from '@/types';

/** One person who answered: the name, where they work and when, two key answers and the way to all of them. */
export default function RespondentRow({
    respondent,
    keys,
    onOpen,
}: {
    respondent: SurveyRespondent;
    keys: string[];
    onOpen: () => void;
}) {
    const shown = keys.flatMap((key) =>
        respondent.answers.filter((answer) => answer.key === key),
    );

    const when =
        respondent.submittedOn === null
            ? 'no ha contestado'
            : `contestó el ${respondent.submittedOn}`;

    return (
        <li className="flex flex-col gap-3 px-5 py-4 sm:px-6 md:flex-row md:items-center md:gap-8">
            <div className="flex min-w-0 flex-1 flex-col gap-1">
                <p className="font-semibold">{respondent.name}</p>
                <p className="text-sm text-muted-foreground">
                    {[respondent.where, when]
                        .filter((part) => part !== null && part !== '')
                        .join(' · ')}
                </p>
            </div>
            <dl className="flex shrink-0 flex-wrap gap-x-8 gap-y-2">
                {shown.map((answer) => (
                    <div
                        key={answer.key}
                        className="flex max-w-[200px] min-w-0 flex-col gap-0.5"
                    >
                        <dt className="truncate text-caption text-muted-foreground">
                            {answer.title}
                        </dt>
                        <dd className="truncate font-medium tabular-nums">
                            {answer.value ?? '—'}
                        </dd>
                    </div>
                ))}
            </dl>
            {respondent.submittedOn !== null && (
                <button
                    type="button"
                    onClick={onOpen}
                    aria-label={`Ver respuestas de ${respondent.name}`}
                    className="inline-flex min-h-11 shrink-0 items-center self-start text-sm font-medium text-primary hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring md:self-center"
                >
                    Ver respuestas
                </button>
            )}
        </li>
    );
}
