import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { groupsShownText } from '@/lib/group-minimum';

/** «Cómo se arma este reporte», closed at the end: where every figure comes from and what the company chose. */
export default function ReportNote({
    anonymous,
    minGroup,
    recommendFloor,
    builderUrl,
}: {
    anonymous: boolean;
    minGroup: number;
    recommendFloor: number;
    /** Where whoever manages the survey changes its main question and goal; null for anyone else. */
    builderUrl: string | null;
}) {
    return (
        <details className="group card p-5 sm:p-6">
            <summary className="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 font-medium [&::-webkit-details-marker]:hidden">
                Cómo se arma este reporte
                <span className="text-sm text-muted-foreground group-open:hidden">
                    Ver
                </span>
                <span className="hidden text-sm text-muted-foreground group-open:inline">
                    Ocultar
                </span>
            </summary>
            <div className="mt-3 flex max-w-[620px] flex-col gap-2 text-sm text-muted-foreground">
                <p>
                    Todo sale solo de las respuestas. La encuesta elige su
                    pregunta principal (si no, la primera de recomendación) y su
                    meta; la aplicación, los valores de sus campos, con los que
                    se suma y se compara.
                </p>
                <p>
                    {anonymous
                        ? groupsShownText(minGroup)
                        : 'Es identificada: se lee en vivo, sin mínimo por grupo.'}{' '}
                    El índice de recomendación, la matriz y lo que distingue a
                    quienes recomiendan se calculan con {recommendFloor}{' '}
                    respuestas o más; el peso de cada pregunta es qué tanto sube
                    la pregunta principal cuando sube ella.
                </p>
                {builderUrl !== null && (
                    <div>
                        <Button variant="outline" size="sm" asChild>
                            <Link href={builderUrl}>
                                Cambiar pregunta principal y meta
                            </Link>
                        </Button>
                    </div>
                )}
            </div>
        </details>
    );
}
