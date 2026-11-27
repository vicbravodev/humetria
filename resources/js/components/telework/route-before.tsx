import { Link } from '@inertiajs/react';
import { useId } from 'react';
import { Button } from '@/components/ui/button';
import { accidentsLine } from '@/lib/telework/route';
import type { RouteAccidents } from '@/types';

/**
 * «Antes de seguir» (board V2-Ruta-N037): the accidents nobody answered, before any stage. One section per center with
 * notices, each titled by its own id so the document never repeats one; the first keeps «before», the id the other routes
 * use for the same block.
 */
export default function RouteBefore({
    accidents,
}: {
    accidents: RouteAccidents[];
}) {
    const id = useId();
    const titleOf = (index: number) =>
        index === 0 ? 'before' : `${id}-${index}`;

    return accidents.map((each, index) => (
        <section
            key={each.href}
            aria-labelledby={titleOf(index)}
            className="flex flex-col gap-3 rounded-xl bg-risk-alto-bg p-6 text-risk-alto-fg"
        >
            <h2 id={titleOf(index)} className="text-sm font-semibold">
                Antes de seguir
            </h2>
            <p className="text-foreground">{accidentsLine(each)}</p>
            <Button asChild variant="outline" size="sm" className="self-start">
                <Link href={each.href}>
                    {each.count === 1
                        ? 'Revisar el aviso'
                        : 'Revisar los avisos'}
                </Link>
            </Button>
        </section>
    ));
}
