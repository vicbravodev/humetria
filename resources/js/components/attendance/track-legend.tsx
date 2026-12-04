import { ChevronDown } from 'lucide-react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import type { LegendItem } from '@/lib/attendance/report-week';
import { cn } from '@/lib/utils';

const ITEMS: Record<
    LegendItem,
    { swatch: string; title: string; text: string }
> = {
    worked: {
        swatch: 'h-3 rounded-mark bg-primary',
        title: 'Barra llena: tiempo trabajado',
        text: 'De una marca a la siguiente. El hueco entre dos barras es una pausa.',
    },
    overtime: {
        swatch: 'h-3 rounded-mark bg-risk-medio',
        title: 'Final de otro color: tiempo extra',
        text: 'Los últimos minutos del día que cuentan como tiempo extra; en rojo, un día de más de 12 h.',
    },
    pause: {
        swatch: 'h-0 border-t-2 border-dotted border-muted-foreground',
        title: 'Línea punteada: pausa',
        text: 'Salió a comer o a descansar y regresó.',
    },
    open: {
        swatch: 'h-3 rounded-mark bg-[repeating-linear-gradient(135deg,var(--muted-foreground)_0,var(--muted-foreground)_2px,var(--muted)_2px,var(--muted)_6px)]',
        title: 'Rayado: falta una marca',
        text: 'Después de una entrada sin salida, o antes de una salida sin entrada. Lo rayado no cuenta hasta que se corrija o se agregue.',
    },
    mark: {
        swatch: 'size-3 rounded-full border-2 border-card bg-foreground',
        title: 'Punto lleno: marca en línea',
        text: 'Pasa el cursor o enfoca un punto para ver su hora.',
    },
    offline: {
        swatch: 'size-3 rounded-full border-2 border-foreground bg-card',
        title: 'Punto vacío: marca sin conexión',
        text: 'Llegó después y cuenta a la hora que declaró la persona. Debajo del día se dice si RH ya la revisó.',
    },
    correction: {
        swatch: 'size-3 rotate-45 rounded-mark border-2 border-card bg-foreground',
        title: 'Rombo: corrección de RH',
        text: 'La marca original se conserva en el registro. Debajo del día se dice qué cambió y por qué.',
    },
};

/** The items drawn as one point, not as a stretch of the line. */
const POINTS = new Set<LegendItem>(['mark', 'offline', 'correction']);

/**
 * «Cómo leer la línea del día», folded until it is wanted: only what the rows of the page show. La línea is drawn on wide
 * screens only, and so is its guide.
 */
export default function TrackLegend({
    items,
}: {
    items: readonly LegendItem[];
}) {
    if (items.length === 0) {
        return null;
    }

    return (
        <Collapsible className="group/legend hidden card xl:block print:hidden">
            <CollapsibleTrigger className="flex min-h-14 w-full items-center justify-between gap-4 rounded-lg px-6 py-3 text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">
                <span className="flex flex-col gap-0.5">
                    <span className="text-card-title">
                        Cómo leer la línea del día
                    </span>
                    <span className="text-sm text-muted-foreground">
                        Guía con ejemplos. Ábrela cuando la necesites.
                    </span>
                </span>
                <ChevronDown
                    aria-hidden
                    className="size-5 shrink-0 text-muted-foreground transition-transform duration-base group-data-[state=open]/legend:rotate-180"
                />
            </CollapsibleTrigger>
            <CollapsibleContent>
                <dl className="grid gap-x-8 gap-y-6 border-t px-6 pt-4 pb-6 sm:grid-cols-2 xl:grid-cols-3">
                    {items.map((item) => (
                        <div key={item} className="flex flex-col gap-2.5">
                            <span
                                aria-hidden
                                className="flex h-8 w-56 items-center rounded-md bg-muted px-3"
                            >
                                <span
                                    className={cn(
                                        ITEMS[item].swatch,
                                        POINTS.has(item) ? '' : 'w-full',
                                    )}
                                />
                            </span>
                            <dt className="text-sm font-semibold">
                                {ITEMS[item].title}
                            </dt>
                            <dd className="text-sm text-muted-foreground">
                                {ITEMS[item].text}
                            </dd>
                        </div>
                    ))}
                </dl>
            </CollapsibleContent>
        </Collapsible>
    );
}
