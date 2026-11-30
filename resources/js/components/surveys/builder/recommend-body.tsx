const POINTS = Array.from({ length: 11 }, (_, point) => String(point));

/** The index of recommendation: a fixed scale of 0 to 10. */
export default function RecommendBody() {
    return (
        <div className="flex flex-col gap-2">
            <div aria-hidden className="grid grid-cols-11 gap-1">
                {POINTS.map((point) => (
                    <span
                        key={point}
                        className="flex h-10 items-center justify-center rounded-md border text-sm text-muted-foreground tabular-nums"
                    >
                        {point}
                    </span>
                ))}
            </div>
            <p className="text-sm text-muted-foreground">
                Escala fija de 0 a 10, con «Nada probable» y «Muy probable» en
                los extremos. El índice se calcula desde 30 respuestas.
            </p>
        </div>
    );
}
