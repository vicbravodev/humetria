import { GroupedList, GroupHeading, ListRow } from 'humetria';

// Small, in capitals, quiet: it names the group below it.
export const AboveAList = () => (
    <section aria-labelledby="add" className="grid w-[380px] gap-3">
        <GroupHeading id="add">Agregar gasto</GroupHeading>
        <GroupedList>
            <ListRow title="Tomar foto del ticket" onSelect={() => undefined} />
            <ListRow title="Subir factura (XML y PDF)" onSelect={() => undefined} />
        </GroupedList>
    </section>
);
