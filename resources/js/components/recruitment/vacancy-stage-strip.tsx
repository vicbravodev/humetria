import { STAGE_COLUMNS } from '@/lib/recruitment/vacancies';
import { cn } from '@/lib/utils';
import type { RecruitmentStageType } from '@/types';

/**
 * The active applications of a vacancy by stage, six columns: a big number and its stage; a zero is dimmed and the stage
 * that waits for RH is underlined.
 */
export default function VacancyStageStrip({
    title,
    stages,
    attention,
}: {
    title: string;
    stages: Record<RecruitmentStageType, number>;
    attention: RecruitmentStageType | null;
}) {
    return (
        <ol
            aria-label={`Postulaciones por etapa de ${title}`}
            className="grid min-w-0 grid-cols-3 overflow-hidden rounded-[10px] bg-muted sm:grid-cols-6"
        >
            {STAGE_COLUMNS.map(({ type, label }, index) => {
                const count = stages[type];

                return (
                    <li
                        key={type}
                        className={cn(
                            'flex flex-col items-center gap-0.5 px-1 py-2.5',
                            index > 0 && 'border-l border-background',
                            index === 3 && 'max-sm:border-l-0',
                            index >= 3 &&
                                'max-sm:border-t max-sm:border-background',
                            attention === type &&
                                'shadow-[inset_0_-3px_0_var(--primary)]',
                        )}
                    >
                        <span
                            className={cn(
                                'text-lg leading-6 tabular-nums',
                                count === 0
                                    ? 'font-medium text-muted-foreground'
                                    : 'font-semibold',
                            )}
                        >
                            {count}
                        </span>
                        <span className="text-xs whitespace-nowrap text-muted-foreground">
                            {label}
                        </span>
                    </li>
                );
            })}
        </ol>
    );
}
