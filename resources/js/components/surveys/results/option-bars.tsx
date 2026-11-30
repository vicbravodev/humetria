import BarMeter from '@/components/humetria/bar-meter';

/** The options of a question, each with its share of the people who answered and its bar. */
export default function OptionBars({
    options,
    multiple,
}: {
    options: { label: string; pct: number }[];
    /** Several could be chosen: the shares do not add up to 100. */
    multiple: boolean;
}) {
    return (
        <div className="flex flex-col gap-3">
            <ul className="flex flex-col gap-4">
                {options.map((option, index) => (
                    <li key={option.label} className="flex flex-col gap-2">
                        <div className="flex items-baseline justify-between gap-4 text-sm">
                            <span className="min-w-0">{option.label}</span>
                            <strong className="text-base font-semibold tabular-nums">
                                {option.pct} %
                            </strong>
                        </div>
                        <BarMeter
                            percent={option.pct}
                            tooltip={`${option.label}: ${option.pct} %`}
                            index={index}
                        />
                    </li>
                ))}
            </ul>
            {multiple && (
                <p className="text-sm text-muted-foreground">
                    Cada persona pudo elegir varias: los porcentajes no suman
                    100.
                </p>
            )}
        </div>
    );
}
