import { Link } from '@inertiajs/react';
import { Banknote, CalendarDays, MapPin, Users } from 'lucide-react';
import PageHeader from '@/components/humetria/page-header';
import PipelineAddCandidate from '@/components/recruitment/pipeline-add-candidate';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { shortDate } from '@/lib/calendar-date';
import type { Option } from '@/lib/option-search';
import { rangeText } from '@/lib/recruitment/requisitions';
import { seatsText, VACANCY_STATUS } from '@/lib/recruitment/vacancies';
import { edit } from '@/routes/tenant/recruitment/vacancies';
import type { PageFact, PipelineVacancy } from '@/types';

/** The facts under the title: its openings, where, its range and when it went out; what it lacks is left out. */
function factsOf(vacancy: PipelineVacancy): PageFact[] {
    return [
        {
            icon: Users,
            text: seatsText(vacancy.seats.filled, vacancy.seats.total),
        },
        ...(vacancy.place === ''
            ? []
            : [{ icon: MapPin, text: vacancy.place }]),
        ...(vacancy.salary === null
            ? []
            : [{ icon: Banknote, text: rangeText(vacancy.salary, true) }]),
        ...(vacancy.publishedOn === null
            ? []
            : [
                  {
                      icon: CalendarDays,
                      text: `Publicada el ${shortDate(vacancy.publishedOn)}`,
                  },
              ]),
    ];
}

/** The vacancy with its state and facts, «Editar vacante» for whoever manages it and «Agregar candidato» for whoever reviews. */
export default function PipelineHeader({
    vacancy,
    canManage,
    sources,
}: {
    vacancy: PipelineVacancy;
    canManage: boolean;
    /** Where a candidate can come from, when the person may add one; null when they may not. */
    sources: Option[] | null;
}) {
    const tenantSlug = useTenantSlug();
    const status = VACANCY_STATUS[vacancy.status];

    return (
        <PageHeader
            caption="Vacante"
            title={vacancy.title}
            status={<Badge variant={status.variant}>{status.label}</Badge>}
            facts={factsOf(vacancy)}
        >
            {canManage && (
                <Button
                    asChild
                    variant="outline"
                    className="max-sm:h-11 max-sm:flex-1"
                >
                    <Link
                        href={edit({ tenant: tenantSlug, vacancy: vacancy.id })}
                    >
                        Editar vacante
                    </Link>
                </Button>
            )}
            {sources !== null && vacancy.status !== 'closed' && (
                <PipelineAddCandidate
                    vacancyId={vacancy.id}
                    sources={sources}
                />
            )}
        </PageHeader>
    );
}
