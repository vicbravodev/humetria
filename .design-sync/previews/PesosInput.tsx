import { Label, PesosInput } from 'humetria';

// An amount in pesos: «$» before, «MXN» after, a plain number typed.
export const Amount = () => (
    <div className="flex w-72 flex-col gap-2">
        <Label htmlFor="advance-amount">Monto del anticipo</Label>
        <PesosInput id="advance-amount" name="amount" defaultValue="15000.50" />
    </div>
);

export const Empty = () => (
    <div className="flex w-72 flex-col gap-2">
        <Label htmlFor="cap-meals">Tope por comida</Label>
        <PesosInput id="cap-meals" name="cap" placeholder="0.00" />
    </div>
);

export const Invalid = () => (
    <div className="flex w-72 flex-col gap-2">
        <Label htmlFor="cap-fuel">Tope de combustible</Label>
        <PesosInput id="cap-fuel" name="cap" defaultValue="-200" aria-invalid />
        <p className="text-sm text-destructive">El tope debe ser mayor a cero.</p>
    </div>
);
