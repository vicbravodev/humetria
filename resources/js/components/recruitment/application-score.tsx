/** «IA · requisitos — Cumple 4 de 5», or «Evaluaciones — 1 de 2», over a bar of one segment each. */
export default function ApplicationScore({
    score,
}: {
    score: { label: string; met: number; of: number };
}) {
    const ai = score.label !== 'Evaluaciones';

    return (
        <div className="flex flex-col gap-1.5">
            <p className="flex justify-between gap-1.5 text-caption text-muted-foreground">
                <span>{score.label}</span>
                <b className="font-semibold text-foreground tabular-nums">
                    {ai
                        ? `Cumple ${score.met} de ${score.of}`
                        : `${score.met} de ${score.of}`}
                </b>
            </p>
            <span
                aria-hidden
                className="grid auto-cols-fr grid-flow-col gap-[3px]"
            >
                {Array.from({ length: score.of }, (_, index) => (
                    <i
                        key={index}
                        className={
                            index < score.met
                                ? 'h-1.5 rounded-mark bg-primary'
                                : 'h-1.5 rounded-mark bg-border'
                        }
                    />
                ))}
            </span>
        </div>
    );
}
