import ConfirmDialog from '@/components/humetria/confirm-dialog';
import Notice from '@/components/humetria/notice';
import StartDatePeriods from '@/components/leave/start-date-periods';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { dateSpan } from '@/lib/leave/format';
import { confirm } from '@/routes/tenant/vacations/start-date-reviews';
import type { LeaveStartDateReview } from '@/types';

const day = (on: string): string => dateSpan(on, on);

/** «El periodo del 1 jun 2025 pasa del año 5 al 6 y suma 2 días»: what confirming does, for its dialog. */
function consequence(review: LeaveStartDateReview): string {
    const moved = review.periods.filter(
        (period) => period.toYears !== period.fromYears,
    );
    const lines = moved.map((period) => {
        const delta = period.toDays - period.fromDays;
        const days =
            delta === 0
                ? ''
                : ` y ${delta > 0 ? 'suma' : 'resta'} ${Math.abs(delta)} ${Math.abs(delta) === 1 ? 'día' : 'días'}`;

        return `El periodo del ${day(period.anniversaryOn)} pasa del año ${period.fromYears} al ${period.toYears}${days}.`;
    });

    return lines.length === 0
        ? 'Ningún periodo cambia de año. Queda en la bitácora.'
        : `${lines.join(' ')} La diferencia queda como un ajuste a tu nombre y su constancia se emite de nuevo para que la firme. Queda en la bitácora.`;
}

/**
 * A start date that changed after periods were granted with the earlier one (criterio C-21): what confirming it does to
 * each period, what it cannot place, and the confirmation, for whoever manages vacations.
 */
export default function StartDateCard({
    review,
    name,
}: {
    review: LeaveStartDateReview;
    name: string;
}) {
    const tenantSlug = useTenantSlug();
    const previous =
        review.previousOn === null ? '' : ` (${day(review.previousOn)})`;

    return (
        <section
            aria-labelledby="start-date-title"
            className="flex flex-col gap-4 card p-4 md:p-6"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 id="start-date-title" className="text-card-title">
                    Fecha de ingreso corregida
                </h2>
                <Badge variant="warning">Por confirmar</Badge>
            </div>
            <p className="max-w-[620px] text-meta text-muted-foreground">
                Su fecha de ingreso cambió al {day(review.startOn)} después de
                otorgarle periodos con la anterior{previous}. Al confirmarla,
                cada periodo toma el año de servicio que le corresponde y la
                diferencia de días queda como un ajuste a nombre de quien
                confirma.
            </p>
            {review.periods.length > 0 && (
                <StartDatePeriods periods={review.periods} />
            )}
            {review.unplaced.map((on) => (
                <Notice key={on}>
                    <strong>
                        El periodo del aniversario del {day(on)} no cae en un
                        aniversario de la nueva fecha.
                    </strong>{' '}
                    No lo movemos: revisa sus días y, si hace falta, ajústalos
                    con «Ajustar saldo» antes de confirmar.
                </Notice>
            ))}
            <div className="flex flex-col gap-3 md:flex-row md:flex-wrap md:items-center md:justify-between">
                <p className="text-meta text-muted-foreground">
                    ¿La fecha está mal? Corrígela en su ficha de Personas; esta
                    revisión cambia con ella.
                </p>
                {review.canConfirm && (
                    <ConfirmDialog
                        trigger={
                            <Button className="w-full md:w-auto">
                                Confirmar fecha
                            </Button>
                        }
                        title={`¿Confirmar el ${day(review.startOn)} como fecha de ingreso de ${name}?`}
                        description={consequence(review)}
                        confirmLabel="Confirmar y reacomodar"
                        dismissLabel="Volver"
                        destructive={false}
                        form={confirm.form({
                            tenant: tenantSlug,
                            review: review.id,
                        })}
                        preserveScroll
                    />
                )}
            </div>
        </section>
    );
}
