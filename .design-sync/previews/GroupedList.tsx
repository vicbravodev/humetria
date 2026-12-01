import { Badge, GroupedList, GroupHeading, ListRow } from 'humetria';

// Portal: rows grouped in one card, the heading outside it.
export const Requests = () => (
    <section aria-labelledby="requests" className="grid w-[380px] gap-3">
        <GroupHeading id="requests">Sus solicitudes</GroupHeading>
        <GroupedList>
            <ListRow title="Viaje a Saltillo" badge={<Badge variant="secondary">Por comprobar</Badge>} meta="Anticipo · 12 de noviembre" value="$4,500.00" href="#" />
            <ListRow title="Comida con proveedor" badge={<Badge>Aprobado</Badge>} meta="Reembolso · 8 de noviembre" value="$860.00" href="#" />
            <ListRow title="Casetas Monterrey–Laredo" meta="Reembolso · 3 de noviembre" value="$1,240.00" href="#" />
        </GroupedList>
    </section>
);
