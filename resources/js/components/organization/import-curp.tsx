import { countOf } from '@/lib/plural';

/**
 * What a ready file does to CURPs, in counts only: who gets one they lacked, who gets a different one, and that an
 * empty cell or a file without the column leaves the one on file. The CURPs themselves never reach the page.
 */
export default function ImportCurp({
    curp,
}: {
    curp: { added: number; replaced: number };
}) {
    const rows = [
        ['CURP: se agrega a quien no la tenía', curp.added],
        [
            'CURP: el archivo trae otra distinta a la registrada, y la reemplaza',
            curp.replaced,
        ],
    ] as const;

    return (
        <section
            aria-labelledby="import-curp"
            data-test="import-curp"
            className="grid gap-3"
        >
            <h2 id="import-curp" className="text-card-title">
                Lo que cambia
            </h2>
            <ul className="divide-y divide-border card text-sm">
                {rows
                    .filter(([, people]) => people > 0)
                    .map(([label, people]) => (
                        <li
                            key={label}
                            className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-5 py-3"
                        >
                            <span>{label}</span>
                            <span className="font-medium tabular-nums">
                                {countOf(people, 'persona', 'personas')}
                            </span>
                        </li>
                    ))}
                <li className="px-5 py-3 text-muted-foreground">
                    Sin la columna, o con la celda vacía, la CURP registrada no
                    se toca
                </li>
            </ul>
        </section>
    );
}
