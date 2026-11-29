import ProgressBar from '@/components/humetria/progress-bar';
import type { LimitFigure } from '@/lib/company-360';

const NUMBER = new Intl.NumberFormat('es-MX');

/** One limit of the summary (tablero Empresa 360): what it uses against what it may, in a figure and a ProgressBar, urgent from 80 %. */
export default function CompanyLimitFigure({
    figure,
}: {
    figure: LimitFigure;
}) {
    return (
        <div data-limit={figure.key} className="grid gap-2 card p-6">
            <span className="text-caption text-muted-foreground uppercase">
                {figure.label}
            </span>
            <p className="tabular-nums">
                <span className="text-kpi">{NUMBER.format(figure.used)}</span>{' '}
                <span className="text-muted-foreground">
                    de {NUMBER.format(figure.of)}
                </span>
            </p>
            <ProgressBar
                value={figure.used}
                max={figure.of}
                label={`${figure.label} en uso`}
                urgent={figure.warn}
            />
        </div>
    );
}
