import { DayBars } from 'humetria';

// Under a KPI: the last seven days, today in full color.
export const LastSevenDays = () => (
    <div className="flex w-72 flex-col gap-2 card p-4">
        <p className="text-caption text-muted-foreground">Anticipos entregados</p>
        <p className="text-xl font-semibold tabular-nums">$38,500.00</p>
        <DayBars values={[4500, 0, 8200, 3100, 6000, 2700, 14000]} />
        <p className="text-meta text-muted-foreground">6 por comprobar · últimos 7 días</p>
    </div>
);
