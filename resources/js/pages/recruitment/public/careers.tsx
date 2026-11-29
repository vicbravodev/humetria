import CareersBoardList from '@/components/recruitment/careers-board-list';
import CareersCheckList from '@/components/recruitment/careers-check-list';
import CareersHero from '@/components/recruitment/careers-hero';
import CareersSection from '@/components/recruitment/careers-section';
import CareersShell from '@/components/recruitment/careers-shell';
import CareersStatement from '@/components/recruitment/careers-statement';
import CareersSteps from '@/components/recruitment/careers-steps';
import CareersTeam from '@/components/recruitment/careers-team';
import CareersValues from '@/components/recruitment/careers-values';
import SeoHead from '@/components/landing/seo-head';
import { Button } from '@/components/ui/button';
import type { CareersBoardProps } from '@/types';

/** The company's job board, without an account (board empleos): rendered in Node and indexed. Each empty section is left out. */
export default function CareersBoard(props: CareersBoardProps) {
    const { company, page } = props;
    const team = page.photos.length > 0 || page.testimonials.length > 0;

    return (
        <CareersShell
            company={company}
            privacyNotice={props.privacyNotice}
            actions={
                <Button asChild variant="outline" className="h-11">
                    <a href="#vacantes">Ver vacantes</a>
                </Button>
            }
        >
            <SeoHead seo={props.seo} />
            <div className="flex flex-col gap-20 pt-6 pb-16 md:pt-12">
                <CareersHero
                    company={company}
                    page={page}
                    openCount={props.openCount}
                    centers={props.options.centers}
                />
                <CareersSection
                    id="vacantes"
                    title="Vacantes abiertas"
                    lead="Cada vacante dice su salario, su horario y lo que pide. Postularse le toma unos 5 minutos desde el celular."
                >
                    <CareersBoardList
                        url={props.seo.canonical}
                        vacancies={props.vacancies}
                        filters={props.filters}
                        options={props.options}
                        openCount={props.openCount}
                    />
                </CareersSection>
                {page.values.length > 0 && (
                    <CareersSection
                        id="valores"
                        title={`Por qué trabajar en ${company}`}
                    >
                        <CareersValues values={page.values} />
                    </CareersSection>
                )}
                {page.benefits.length > 0 && (
                    <CareersSection
                        id="prestaciones"
                        title="Prestaciones para todo el personal"
                        lead="Además de lo que marca la ley. Cada vacante dice las suyas."
                    >
                        <CareersCheckList
                            items={page.benefits}
                            className="grid grid-cols-[repeat(auto-fit,minmax(240px,1fr))] gap-x-8 gap-y-4 rounded-[14px] border bg-card p-6 text-base"
                        />
                    </CareersSection>
                )}
                {team && (
                    <CareersSection
                        id="equipo"
                        title="Conozca al equipo y los lugares"
                    >
                        <CareersTeam
                            photos={page.photos}
                            testimonials={page.testimonials}
                        />
                    </CareersSection>
                )}
                <CareersSection
                    id="proceso"
                    title="Qué pasa después de postularse"
                    lead="Le avisamos por correo en cada paso, y con su enlace personal puede ver en qué va su postulación."
                >
                    <CareersSteps steps={page.steps} />
                </CareersSection>
                <div className="mx-auto w-full max-w-[1120px] px-4 md:px-10">
                    <CareersStatement statement={props.statement} />
                </div>
            </div>
        </CareersShell>
    );
}
