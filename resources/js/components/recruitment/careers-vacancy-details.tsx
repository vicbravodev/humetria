import { ArrowRight } from 'lucide-react';
import CareersCheckList from '@/components/recruitment/careers-check-list';
import CareersRequirements from '@/components/recruitment/careers-requirements';
import CareersTimeline from '@/components/recruitment/careers-timeline';
import CareersVacancyBlock from '@/components/recruitment/careers-vacancy-block';
import CareersWhere from '@/components/recruitment/careers-where';
import type { CareersVacancy } from '@/types';

/** What the vacancy is, day to day: its tasks, what it asks, what it offers, where it is done and how the process goes. */
export default function CareersVacancyDetails({
    vacancy,
}: {
    vacancy: CareersVacancy;
}) {
    const asks = vacancy.required.length > 0 || vacancy.desirable.length > 0;

    return (
        <>
            {vacancy.dailyTasks.length > 0 && (
                <CareersVacancyBlock id="s-do" title="Lo que hará día a día">
                    <CareersCheckList
                        items={vacancy.dailyTasks}
                        icon={ArrowRight}
                    />
                </CareersVacancyBlock>
            )}
            {asks && (
                <CareersVacancyBlock id="s-ask" title="Lo que pedimos">
                    <CareersRequirements
                        required={vacancy.required}
                        desirable={vacancy.desirable}
                    />
                </CareersVacancyBlock>
            )}
            {vacancy.benefits.length > 0 && (
                <CareersVacancyBlock
                    id="s-perks"
                    title="Prestaciones de este puesto"
                >
                    <CareersCheckList
                        items={vacancy.benefits}
                        className="grid grid-cols-[repeat(auto-fit,minmax(240px,1fr))] gap-3 [&>li]:rounded-[14px] [&>li]:border [&>li]:bg-card [&>li]:p-4 [&>li]:text-base [&>li]:font-semibold"
                    />
                </CareersVacancyBlock>
            )}
            {vacancy.where !== null && (
                <CareersVacancyBlock id="s-where" title="Dónde trabajará">
                    <CareersWhere where={vacancy.where} title={vacancy.title} />
                </CareersVacancyBlock>
            )}
            <CareersVacancyBlock id="s-proc" title="Cómo es el proceso">
                <p className="-mt-1.5 text-muted-foreground">
                    Le avisamos por correo en cada paso. Con su enlace personal
                    ve en qué va, sin crear cuenta.
                </p>
                <CareersTimeline steps={vacancy.steps} />
            </CareersVacancyBlock>
        </>
    );
}
