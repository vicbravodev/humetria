import SeoHead from '@/components/landing/seo-head';
import CareersApplyForm from '@/components/recruitment/careers-apply-form';
import CareersShareButton from '@/components/recruitment/careers-share-button';
import CareersShell from '@/components/recruitment/careers-shell';
import CareersStatement from '@/components/recruitment/careers-statement';
import CareersVacancyDetails from '@/components/recruitment/careers-vacancy-details';
import CareersVacancyIntro from '@/components/recruitment/careers-vacancy-intro';
import CareersVacancySummary from '@/components/recruitment/careers-vacancy-summary';
import { Button } from '@/components/ui/button';
import type { CareersVacancyProps } from '@/types';

/** One open vacancy, without an account (board vacante-publica): rendered in Node, indexed, with its JobPosting for Google. */
export default function CareersVacancyPage(props: CareersVacancyProps) {
    const { company, vacancy } = props;
    const apply =
        vacancy.facts.salary === null
            ? 'Postularme'
            : `Postularme · ${vacancy.facts.salary}`;

    return (
        <CareersShell
            company={company}
            privacyNotice={props.privacyNotice}
            actions={
                <div className="hidden items-center gap-2 md:flex">
                    <CareersShareButton
                        title={vacancy.title}
                        url={vacancy.url}
                    />
                    <Button asChild className="h-11">
                        <a href="#apply">Postularme</a>
                    </Button>
                </div>
            }
            bar={
                <>
                    <CareersShareButton
                        title={vacancy.title}
                        url={vacancy.url}
                        compact
                    />
                    <Button asChild className="h-12 flex-1 text-[1.0625rem]">
                        <a href="#apply">{apply}</a>
                    </Button>
                </>
            }
        >
            <SeoHead seo={props.seo} />
            <div className="flex flex-col gap-10 pt-6 pb-16 md:pt-8">
                <CareersVacancyIntro
                    company={company}
                    boardUrl={props.boardUrl}
                    cover={props.cover}
                    vacancy={vacancy}
                />
                <div className="mx-auto grid w-full max-w-[1120px] items-start gap-12 px-4 md:grid-cols-[minmax(0,1fr)_320px] md:px-10">
                    <div className="flex min-w-0 flex-col gap-12">
                        <CareersVacancyDetails vacancy={vacancy} />
                        <CareersStatement statement={props.statement} />
                        <CareersApplyForm
                            company={company}
                            title={vacancy.title}
                            place={vacancy.facts.place}
                            url={vacancy.url}
                            form={props.form}
                            hasNotice={props.privacyNotice !== null}
                        />
                    </div>
                    <CareersVacancySummary
                        vacancy={vacancy}
                        share={props.share}
                    />
                </div>
            </div>
        </CareersShell>
    );
}
