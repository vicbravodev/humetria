import { Link } from '@inertiajs/react';
import { CalendarClock, Hourglass, Inbox } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import CountingFigure from '@/components/humetria/counting-figure';
import KpiCard from '@/components/humetria/kpi-card';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { countOf, plural } from '@/lib/plural';
import { index as balances } from '@/routes/tenant/vacations/balances';
import { index as requests } from '@/routes/tenant/vacations/requests';
import type { LeaveSummary } from '@/types';

const WHOLE = new Intl.NumberFormat('es-MX');
const whole = (value: number): string => WHOLE.format(value);
const LINK = 'touch-hit underline-offset-4 hover:underline';

function label(Icon: LucideIcon, text: string) {
    return (
        <span className="inline-flex items-center gap-2">
            <Icon aria-hidden className="size-4" />
            {text}
        </span>
    );
}

/**
 * The three numbers of the overview, one leading and two behind it: what waits for RH (with what waits for the managers),
 * the windows about to close and the days still owed. Who is out is a line of the header, not a card.
 */
export default function SummaryKpis({ summary }: { summary: LeaveSummary }) {
    const tenantSlug = useTenantSlug();

    return (
        <section
            aria-labelledby="leave-summary"
            className="flex flex-col gap-3"
        >
            <h2 id="leave-summary" className="sr-only">
                Resumen de vacaciones
            </h2>
            <div className="grid gap-4 md:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]">
                <KpiCard
                    label={label(Inbox, 'Esperan tu respuesta')}
                    value={
                        <CountingFigure
                            value={summary.escalated}
                            text={whole(summary.escalated)}
                            format={whole}
                        />
                    }
                    note={
                        summary.pending > 0 ? (
                            <Link
                                href={requests.url(tenantSlug, {
                                    query: { tab: 'waiting' },
                                })}
                                className={LINK}
                            >
                                {summary.pending}{' '}
                                {plural(summary.pending, 'espera', 'esperan')} a
                                su jefe
                            </Link>
                        ) : (
                            'Ninguna espera a un jefe'
                        )
                    }
                />
                <KpiCard
                    label={label(CalendarClock, 'Ventanas por cerrar')}
                    value={
                        <CountingFigure
                            value={summary.windowsClosing}
                            text={whole(summary.windowsClosing)}
                            format={whole}
                        />
                    }
                    note="Periodos con plazo por vencer o vencido"
                />
                <KpiCard
                    label={label(Hourglass, 'Días por disfrutar')}
                    value={
                        <CountingFigure
                            value={summary.liabilityDays}
                            text={whole(summary.liabilityDays)}
                            format={whole}
                        />
                    }
                    note={
                        <>
                            {countOf(summary.periods, 'periodo', 'periodos')} ·{' '}
                            {summary.prescribableDays > 0 ? (
                                <Link
                                    href={balances.url(tenantSlug)}
                                    className={LINK}
                                >
                                    {countOf(
                                        summary.prescribableDays,
                                        'día podría prescribir',
                                        'días podrían prescribir',
                                    )}
                                </Link>
                            ) : (
                                'ninguno por prescribir'
                            )}
                        </>
                    }
                />
            </div>
            {summary.prescribableDays > 0 && (
                <p className="text-meta text-muted-foreground">
                    Siguen en el saldo: oponer la prescripción es decisión de la
                    empresa.
                </p>
            )}
        </section>
    );
}
