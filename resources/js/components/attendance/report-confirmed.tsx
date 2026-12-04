import KpiCard from '@/components/humetria/kpi-card';
import ProgressBar from '@/components/humetria/progress-bar';
import { confirmedHint } from '@/lib/attendance/report-findings';

/**
 * «Días confirmados» (board A7): the share of the period's days whose week the person confirmed, a key figure like the
 * other two, with its bar under it.
 */
export default function ReportConfirmed({
    percent,
    confirmed,
    days,
}: {
    percent: number;
    confirmed: number;
    days: number;
}) {
    return (
        <KpiCard
            label="Días confirmados"
            value={`${percent} %`}
            meter={
                <ProgressBar
                    value={confirmed}
                    max={days}
                    label="Días confirmados"
                />
            }
            note={confirmedHint(confirmed, days)}
        />
    );
}
