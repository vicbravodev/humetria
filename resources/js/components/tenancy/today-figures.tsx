import CountingFigure from '@/components/humetria/counting-figure';
import { pesos } from '@/lib/overview';
import { countOf } from '@/lib/plural';
import type { PlatformOverviewData } from '@/types';

/** The three figures on top of «Resumen» (tablero Hoy; the design system allows three a screen): what is running, what ends soon and what is owed. Who went quiet is in «Atiende primero». */
export default function TodayFigures({
    companies,
    overdue,
}: Pick<PlatformOverviewData, 'companies' | 'overdue'>) {
    const figures = [
        {
            label: 'Empresas activas',
            amount: companies.active,
            format: String,
            caption: `${companies.all} en total · ${companies.trial} en prueba`,
        },
        {
            label: 'Prueba por vencer',
            amount: companies.trial_ending,
            format: String,
            caption: 'en los próximos 7 días',
        },
        {
            label: 'Por cobrar vencido',
            amount: overdue.cents,
            format: pesos,
            caption: countOf(overdue.accounts.length, 'cuenta', 'cuentas'),
        },
    ];

    return (
        <div className="grid gap-4 sm:grid-cols-3">
            {figures.map((figure) => (
                <section
                    key={figure.label}
                    className="grid content-start gap-1 card p-6"
                >
                    <h2 className="text-caption font-medium caps text-muted-foreground">
                        {figure.label}
                    </h2>
                    <p className="text-[32px] leading-10 font-semibold tracking-[-0.01em] tabular-nums">
                        <CountingFigure
                            value={figure.amount}
                            text={figure.format(figure.amount)}
                            format={figure.format}
                        />
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {figure.caption}
                    </p>
                </section>
            ))}
        </div>
    );
}
