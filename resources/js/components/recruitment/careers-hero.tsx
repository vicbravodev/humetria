import { ArrowDown } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { heroFacts } from '@/lib/recruitment/careers';
import { cn } from '@/lib/utils';
import type { CareersOption, CareersPublicContent } from '@/types';

/**
 * The top of the job board: the company's proposal, the way to its vacancies and to its process, its three facts (or how many
 * vacancies are open and where, when it wrote none) and its cover photo. Without a cover the text takes the whole width; without a proposal, the company's name says it.
 */
export default function CareersHero({
    company,
    page,
    openCount,
    centers,
}: {
    company: string;
    page: CareersPublicContent;
    openCount: number;
    /** The centers with an open vacancy: the facts say how many when the company wrote none. */
    centers: CareersOption[];
}) {
    const facts = heroFacts(page.facts, openCount, centers);

    return (
        <section
            aria-labelledby="hero-title"
            className={cn(
                'mx-auto grid w-full max-w-[1120px] items-center gap-6 px-4 md:gap-12 md:px-10',
                page.cover !== null &&
                    'md:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]',
            )}
        >
            <div className="flex max-w-[760px] flex-col gap-5">
                <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                    Empleos en {company}
                </p>
                <h1
                    id="hero-title"
                    className="text-[2rem] leading-10 font-semibold tracking-[-0.02em] text-balance md:text-[2.75rem] md:leading-[3.25rem]"
                >
                    {page.headline ?? `Trabaje en ${company}`}
                </h1>
                {page.pitch !== null && (
                    <p className="text-muted-foreground">{page.pitch}</p>
                )}
                <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                    <Button asChild size="lg" className="h-12 text-[1.0625rem]">
                        <a href="#vacantes">
                            {openCount === 1
                                ? 'Ver la vacante'
                                : `Ver las ${openCount} vacantes`}
                            <ArrowDown aria-hidden />
                        </a>
                    </Button>
                    <Button
                        asChild
                        size="lg"
                        variant="outline"
                        className="h-12"
                    >
                        <a href="#proceso">Cómo es el proceso</a>
                    </Button>
                </div>
                {facts.length > 0 && (
                    <ul className="flex flex-wrap gap-x-10 gap-y-4">
                        {facts.map((fact) => (
                            <li key={fact.label}>
                                <b className="block text-2xl font-semibold tabular-nums">
                                    {fact.value}
                                </b>
                                <span className="text-base text-muted-foreground">
                                    {fact.label}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            {page.cover !== null && (
                <img
                    src={page.cover}
                    alt={`El equipo de ${company}`}
                    className="aspect-[4/3] w-full rounded-2xl object-cover md:min-h-[400px]"
                />
            )}
        </section>
    );
}
