import { useState } from 'react';
import InternalVacancyApply from '@/components/recruitment/internal-vacancy-apply';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { describeDate } from '@/lib/calendar-date';
import type { InternalVacancyRow } from '@/types';

/**
 * One vacancy of «Vacantes internas»: what it is, where and how much, «Ver el puesto» to read it and «Postularme», or how
 * their application stands once they applied.
 */
export default function InternalVacancyCard({
    slug,
    vacancy,
}: {
    slug: string;
    vacancy: InternalVacancyRow;
}) {
    const [open, setOpen] = useState(false);
    const headingId = `vacancy-${vacancy.id}`;

    return (
        <Collapsible open={open} onOpenChange={setOpen} asChild>
            <article
                aria-labelledby={headingId}
                className="flex flex-col gap-2.5 card p-4"
            >
                <Badge variant="outline" className="self-start">
                    {vacancy.kind}
                </Badge>
                <div className="flex flex-col gap-0.5">
                    <h2 id={headingId} className="text-lg font-semibold">
                        {vacancy.title}
                    </h2>
                    {vacancy.where !== null && (
                        <span className="text-muted-foreground">
                            {vacancy.where}
                        </span>
                    )}
                    {vacancy.pay !== null && (
                        <span className="tabular-nums">{vacancy.pay}</span>
                    )}
                </div>
                <CollapsibleContent>
                    <p className="whitespace-pre-line">
                        {vacancy.description ??
                            'Recursos Humanos aún no describe este puesto.'}
                    </p>
                </CollapsibleContent>
                {vacancy.applied === null ? (
                    vacancy.open && (
                        <InternalVacancyApply
                            slug={slug}
                            vacancyId={vacancy.id}
                            ai={vacancy.ai}
                            read={
                                <CollapsibleTrigger asChild>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="h-12 flex-1 text-base"
                                    >
                                        {open
                                            ? 'Ocultar el puesto'
                                            : 'Ver el puesto'}
                                    </Button>
                                </CollapsibleTrigger>
                            }
                        />
                    )
                ) : (
                    <p className="rounded-lg bg-accent px-3 py-2.5">
                        Se postuló el{' '}
                        {describeDate(vacancy.applied.on) ?? vacancy.applied.on}
                        . {vacancy.applied.note}
                    </p>
                )}
            </article>
        </Collapsible>
    );
}
