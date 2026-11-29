import KpiCard from '@/components/humetria/kpi-card';

/** One figure of the report (design system: KpiCard), with what it counts. */
export default function ReportFigure({
    label,
    value,
    hint,
}: {
    label: string;
    value: string;
    hint: string;
}) {
    return <KpiCard label={label} value={value} note={hint} />;
}
