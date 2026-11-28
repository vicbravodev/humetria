export type MetricsKpi = { label: string; value: string; definition: string };

/** One bar of «Conversión por etapa» or «De dónde llegó quien se contrató», already written by the server. */
export type MetricsBar = {
    name: string;
    percent: number;
    text: string;
    note?: string;
};

/** One column of «Tiempo para cubrir, por mes»: its height against the slowest month, 0 to 100. */
export type MetricsMonth = {
    key: string;
    label: string;
    valueText: string;
    tooltip: string;
    percent: number;
};

export type MetricsFilters = {
    center: { value: string; label: string } | null;
    area: string | null;
    period: string;
};

export type RecruitmentMetricsProps = {
    filters: MetricsFilters;
    periods: { value: string; label: string }[];
    empty: boolean;
    summary: string;
    kpis: MetricsKpi[];
    funnel: MetricsBar[];
    sources: MetricsBar[];
    months: MetricsMonth[];
    /** Whoever manages vacancies downloads the evidence of the NMX-R-025: it carries the kits and the tabulator. */
    canExportEvidence: boolean;
};
