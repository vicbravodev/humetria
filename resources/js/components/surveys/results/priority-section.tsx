import PriorityChart from '@/components/surveys/results/priority-chart';
import QuadrantBoxes from '@/components/surveys/results/quadrant-boxes';
import type { SurveyPriorityMatrix } from '@/types';

/** «Qué atender primero»: the matrix and its four boxes; until there are enough answers, what makes it appear. */
export default function PrioritySection({
    matrix,
    recommend,
    floor,
}: {
    matrix: SurveyPriorityMatrix | null;
    /** Whether the main question is a recommendation, which the weight is on. */
    recommend: boolean;
    floor: number;
}) {
    const weighsOn = recommend ? 'el índice' : 'la pregunta principal';

    return (
        <section
            className="flex flex-col gap-4 card p-5 sm:p-6"
            aria-labelledby="prioridades"
        >
            <div className="flex flex-col gap-1">
                <h2 id="prioridades" className="text-xl font-semibold">
                    Qué atender primero
                </h2>
                <p className="text-sm text-muted-foreground">
                    Cada punto es una pregunta. La línea vertical es el promedio
                    de esta encuesta: a su izquierda quiere decir «peor que las
                    demás preguntas», no «mal». Arriba, lo que más mueve{' '}
                    {weighsOn}.
                </p>
            </div>
            {matrix === null ? (
                <p className="text-sm text-muted-foreground">
                    Aparece cuando la pregunta principal tiene {floor}{' '}
                    respuestas o más y hay escalas o una matriz que comparar.
                </p>
            ) : (
                <>
                    <div className="grid items-center gap-6 2xl:grid-cols-2">
                        <PriorityChart matrix={matrix} weighsOn={weighsOn} />
                        <QuadrantBoxes matrix={matrix} />
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Las cuatro cajas siguen el acomodo de la gráfica: arriba
                        lo que más mueve {weighsOn}, a la derecha lo que queda
                        arriba del promedio. El peso es qué tanto sube{' '}
                        {weighsOn} cuando sube esa pregunta.
                    </p>
                </>
            )}
        </section>
    );
}
