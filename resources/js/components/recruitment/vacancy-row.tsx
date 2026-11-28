import { Link } from '@inertiajs/react';
import { CircleAlert, Inbox } from 'lucide-react';
import VacancyRowMenu from '@/components/recruitment/vacancy-row-menu';
import VacancySeats from '@/components/recruitment/vacancy-seats';
import VacancyStageStrip from '@/components/recruitment/vacancy-stage-strip';
import { Badge } from '@/components/ui/badge';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { shortDate } from '@/lib/calendar-date';
import { VACANCY_STATUS } from '@/lib/recruitment/vacancies';
import { edit } from '@/routes/tenant/recruitment/vacancies';
import type { VacancyRow as Row } from '@/types';

/** When the vacancy went out, or closed; a draft has neither. */
function dateLine(vacancy: Row): string | null {
    if (vacancy.status === 'closed' && vacancy.closedOn !== null) {
        return `Cerrada el ${shortDate(vacancy.closedOn)}`;
    }

    return vacancy.publishedOn === null
        ? null
        : `Publicada el ${shortDate(vacancy.publishedOn)}`;
}

/**
 * One vacancy of the list: its title and state, where it is and its openings; its applications by stage; what it waits
 * for and when it went out; and its menu.
 */
export default function VacancyRow({
    vacancy,
    canManage,
}: {
    vacancy: Row;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const status = VACANCY_STATUS[vacancy.status];
    const missingRange = vacancy.todo === 'Falta el rango salarial';
    const date = dateLine(vacancy);
    const TodoIcon = missingRange ? CircleAlert : Inbox;

    return (
        <li className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-4 p-4 min-[1180px]:grid-cols-[minmax(240px,1.2fr)_minmax(420px,2fr)_minmax(150px,auto)_40px] min-[1180px]:gap-6 md:px-6 md:py-5 [&+&]:border-t">
            <div className="flex min-w-0 flex-col gap-1.5">
                <div className="flex flex-wrap items-center gap-2">
                    {canManage ? (
                        <Link
                            href={edit({
                                tenant: tenantSlug,
                                vacancy: vacancy.id,
                            })}
                            className="leading-6 font-semibold text-foreground no-underline hover:text-primary"
                        >
                            {vacancy.title}
                        </Link>
                    ) : (
                        <span className="leading-6 font-semibold">
                            {vacancy.title}
                        </span>
                    )}
                    <Badge variant={status.variant}>{status.label}</Badge>
                </div>
                <span className="text-sm text-muted-foreground">
                    {vacancy.where}
                </span>
                <VacancySeats {...vacancy.seats} />
            </div>
            <div className="col-span-full min-[1180px]:col-span-1">
                <VacancyStageStrip
                    vacancyId={vacancy.id}
                    title={vacancy.title}
                    stages={vacancy.stages}
                    attention={
                        vacancy.todo !== null && !missingRange
                            ? 'applied'
                            : null
                    }
                />
            </div>
            <div className="col-span-full flex flex-wrap items-center gap-x-3 gap-y-1 min-[1180px]:col-span-1 min-[1180px]:flex-col min-[1180px]:items-start">
                {vacancy.todo !== null && (
                    <span className="inline-flex items-center gap-1.5 text-sm font-semibold">
                        <TodoIcon aria-hidden className="size-4 text-primary" />
                        {vacancy.todo}
                    </span>
                )}
                {date !== null && (
                    <span className="text-sm text-muted-foreground">
                        {date}
                    </span>
                )}
            </div>
            <div className="col-start-2 row-start-1 justify-self-end min-[1180px]:col-start-auto min-[1180px]:row-start-auto">
                {canManage && <VacancyRowMenu vacancy={vacancy} />}
            </div>
        </li>
    );
}
