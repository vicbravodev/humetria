import { TrendLine } from 'humetria';

// Under a KPI of the expenses summary: the last six months, as wide as its card.
export const Approved = () => (
    <div className="flex w-72 flex-col gap-2 card p-4">
        <p className="text-caption text-muted-foreground">Aprobado</p>
        <p className="text-xl font-semibold tabular-nums">$184,320.00</p>
        <TrendLine values={[92000, 118500, 104200, 131000, 158900, 184320]} />
        <p className="text-meta text-muted-foreground">42 solicitudes · últimos 6 meses</p>
    </div>
);

export const Overdue = () => (
    <div className="flex w-72 flex-col gap-2 card p-4">
        <p className="text-caption text-muted-foreground">Vencidos</p>
        <p className="text-xl font-semibold tabular-nums">$12,840.00</p>
        <TrendLine tone="destructive" values={[3200, 5400, 4100, 7900, 9800, 12840]} />
        <p className="text-meta text-muted-foreground">Solo lo que falta por comprobar · 4 anticipos</p>
    </div>
);
