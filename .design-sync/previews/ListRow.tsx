import { Badge, GroupedList, ListRow } from 'humetria';

// Every shape of a row, inside its GroupedList: a link, a row that opens a sheet, a note that wraps, a plain row.
export const Shapes = () => (
    <div className="w-[380px]">
        <GroupedList label="Gastos del viaje">
            <ListRow title="Hotel Saltillo" badge={<Badge>Aceptado</Badge>} meta="Hospedaje · 13 de noviembre" value="$2,180.00" href="#" />
            <ListRow
                title="Combustible"
                badge={<Badge variant="warning">Excede la política</Badge>}
                meta="Combustible · 12 de noviembre"
                note="El tope es de $1,000.00 por día; la diferencia de $240.00 la cubre usted."
                value="$1,240.00"
                onSelect={() => undefined}
            />
            <ListRow title="Comida" meta="Comidas · 12 de noviembre" value="$420.00" />
        </GroupedList>
    </div>
);
