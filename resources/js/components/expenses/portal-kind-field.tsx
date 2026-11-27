import type { PortalExpenseRequest } from '@/types';

type Kind = PortalExpenseRequest['kind'];

const KINDS: { kind: Kind; name: string }[] = [
    { kind: 'advance', name: 'Anticipo' },
    { kind: 'reimbursement', name: 'Reembolso' },
];

/** What the person asks for: an advance, before spending, or a reimbursement of what they already spent. Options of 48 px. */
export default function PortalKindField({
    value,
    onChange,
}: {
    value: Kind;
    onChange: (kind: Kind) => void;
}) {
    return (
        <fieldset className="grid grid-cols-2 gap-2">
            <legend className="col-span-2 mb-2 text-base font-medium">
                ¿Qué necesita?
            </legend>
            {KINDS.map(({ kind, name }) => (
                <label key={kind} className="relative block">
                    <input
                        type="radio"
                        name="kind"
                        value={kind}
                        checked={value === kind}
                        onChange={() => onChange(kind)}
                        className="peer absolute inset-0 m-0 cursor-pointer opacity-0"
                    />
                    <span className="flex min-h-12 items-center justify-center rounded-lg border border-input bg-background px-2 text-center text-base transition-colors duration-150 ease-out peer-checked:border-2 peer-checked:border-primary peer-checked:bg-accent peer-checked:font-semibold peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-ring">
                        {name}
                    </span>
                </label>
            ))}
            <p className="col-span-2 text-sm text-muted-foreground">
                {value === 'advance'
                    ? 'El dinero antes de su gasto. Después lo comprueba con sus facturas.'
                    : 'Lo que ya gastó, con el comprobante de cada gasto.'}
            </p>
        </fieldset>
    );
}
