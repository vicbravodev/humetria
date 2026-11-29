import { CountingFigure } from 'humetria';

// Shown at rest (`ready={false}` holds the final text): a capture taken mid-count would differ on every sync. In the app it
// counts as the board opens and when the figure changes by the person's action.
const people = (value: number) => `${Math.round(value).toLocaleString('es-MX')} personas`;
const pesos = (value: number) => `$${Math.round(value).toLocaleString('es-MX')}`;

export const PeopleWhoAnswered = () => (
    <p className="text-kpi">
        <CountingFigure value={142} text="142 personas" format={people} ready={false} />
    </p>
);

export const ApprovedBudget = () => (
    <p className="text-h3 text-muted-foreground">
        <CountingFigure value={1250000} text="$1,250,000" format={pesos} ready={false} />
    </p>
);
