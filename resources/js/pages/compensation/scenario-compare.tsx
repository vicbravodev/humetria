import { Head, setLayoutProps } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import CompareCard from '@/components/compensation/compare-card';
import CompareDistance from '@/components/compensation/compare-distance';
import ScenarioCompareTable from '@/components/compensation/scenario-compare-table';
import PageHeader from '@/components/humetria/page-header';
import { Button } from '@/components/ui/button';
import { useScenarioCrumbs } from '@/hooks/use-scenario-routes';
import type {
    CompareDistance as Distance,
    CompareMidpoint,
    CompareMoves,
    CompareRow,
    CompareScenario,
    CompareTotals,
} from '@/types';

/** «Comparar escenarios» (board V4-Comp-Comparar): from the cheapest, the distance to negotiate and each concept. */
export default function ScenarioCompare(props: {
    scenarios: CompareScenario[];
    rows: CompareRow[];
    totals: CompareTotals;
    distance: Distance;
    moves: CompareMoves;
    midpoint: CompareMidpoint | null;
}) {
    const breadcrumbs = useScenarioCrumbs({ title: 'Comparar' });
    setLayoutProps({ breadcrumbs });

    return (
        <>
            <Head title="Comparar escenarios · Compensación" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    caption="Compensación"
                    title="Comparar escenarios"
                    description="Ordenados del más barato al más caro. Abajo, lo que separa a los dos más caros: la distancia a negociar."
                >
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => window.print()}
                        className="print:hidden"
                    >
                        <Printer aria-hidden />
                        Imprimir comparación
                    </Button>
                </PageHeader>
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-[repeat(auto-fit,minmax(240px,1fr))]">
                    {props.scenarios.map((scenario) => (
                        <CompareCard key={scenario.id} scenario={scenario} />
                    ))}
                </div>
                <CompareDistance
                    distance={props.distance}
                    moves={props.moves}
                    midpoint={props.midpoint}
                />
                <ScenarioCompareTable
                    scenarios={props.scenarios}
                    rows={props.rows}
                    totals={props.totals}
                />
            </div>
        </>
    );
}
