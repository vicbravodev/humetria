import { SegmentedBar } from 'humetria';

const rows = [
    { key: 'viaticos', label: 'Viáticos', percent: '46.5' },
    { key: 'combustible', label: 'Combustible', percent: '28.0' },
    { key: 'comidas', label: 'Comidas', percent: '15.5' },
    { key: 'papeleria', label: 'Papelería', percent: '10.0' },
];

// What was proven, by category: each part as long as its share.
export const ByCategory = () => (
    <div className="flex w-96 flex-col gap-3">
        <SegmentedBar
            label={rows.map((row) => `${row.label} ${row.percent} %`).join(', ')}
            segments={rows}
        />
        <p className="text-meta text-muted-foreground">Viáticos 46.5 % · Combustible 28.0 % · Comidas 15.5 % · Papelería 10.0 %</p>
    </div>
);

export const TwoParts = () => (
    <div className="w-96">
        <SegmentedBar
            label="Comprobado 72 %, por comprobar 28 %"
            segments={[
                { key: 'proven', label: 'Comprobado', percent: '72' },
                { key: 'open', label: 'Por comprobar', percent: '28', tone: 'bg-muted' },
            ]}
        />
    </div>
);
