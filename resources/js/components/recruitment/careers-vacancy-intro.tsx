import { ArrowLeft } from 'lucide-react';
import CareersKeyFacts from '@/components/recruitment/careers-key-facts';
import { Badge } from '@/components/ui/badge';
import { openingsText } from '@/lib/recruitment/careers-board';
import type { CareersVacancyProps } from '@/types';

/** The top of a vacancy: the way back to the board, its photo, what it is and its key facts. */
export default function CareersVacancyIntro({
    company,
    boardUrl,
    cover,
    vacancy,
}: Pick<CareersVacancyProps, 'company' | 'boardUrl' | 'cover' | 'vacancy'>) {
    const meta = [vacancy.publishedOn, openingsText(vacancy.openings)].filter(
        (part) => part !== null,
    );

    return (
        <div className="mx-auto flex w-full max-w-[1120px] flex-col gap-6 px-4 md:px-10">
            <a
                href={boardUrl}
                className="inline-flex min-h-11 items-center gap-1.5 self-start text-base font-medium"
            >
                <ArrowLeft aria-hidden className="size-[18px]" />
                Todas las vacantes de {company}
            </a>
            {cover !== null && (
                <img
                    src={cover}
                    alt={`Donde trabajará en ${company}`}
                    className="h-[180px] w-full rounded-2xl object-cover md:h-[260px]"
                />
            )}
            <div className="flex max-w-[820px] flex-col gap-3">
                <div className="flex flex-wrap items-center gap-2.5">
                    {vacancy.area !== null && (
                        <Badge variant="secondary">{vacancy.area}</Badge>
                    )}
                    {meta.length > 0 && (
                        <span className="text-base text-muted-foreground">
                            {meta.join(' · ')}
                        </span>
                    )}
                </div>
                <h1 className="text-[1.75rem] leading-9 font-semibold tracking-[-0.02em] text-balance md:text-[2.5rem] md:leading-[3rem]">
                    {vacancy.title}
                </h1>
                {vacancy.summary !== null && (
                    <p className="whitespace-pre-line text-muted-foreground">
                        {vacancy.summary}
                    </p>
                )}
            </div>
            <CareersKeyFacts facts={vacancy.facts} />
        </div>
    );
}
