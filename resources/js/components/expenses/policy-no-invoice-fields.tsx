import PesosInput from '@/components/humetria/pesos-input';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import type { ExpensePolicyRow } from '@/types';

const FIELDS = [
    {
        id: 'policy-no-invoice',
        name: 'no_invoice_cap',
        label: 'Tope sin factura por gasto',
        hint: 'Lo más que se acepta de un gasto sin factura. Déjalo vacío si no hace falta.',
        value: (policy: ExpensePolicyRow) => policy.noInvoiceCap,
    },
    {
        id: 'policy-no-invoice-request',
        name: 'no_invoice_request_cap',
        label: 'Tope sin factura por solicitud',
        hint: 'Lo más que suman los gastos sin factura de una solicitud. Déjalo vacío si no hace falta.',
        value: (policy: ExpensePolicyRow) => policy.noInvoiceRequestCap,
    },
];

/**
 * The caps without invoice of a policy, in pesos (C-17): of each expense, and of all a request adds up. Going past either
 * does not block: the line is marked and whoever reviews it sees it.
 */
export default function PolicyNoInvoiceFields({
    policy,
    errors,
}: {
    policy: ExpensePolicyRow | null;
    errors: Partial<Record<string, string>>;
}) {
    return FIELDS.map((field) => (
        <div key={field.id} className="grid gap-2">
            <Label htmlFor={field.id}>{field.label}</Label>
            <PesosInput
                id={field.id}
                name={field.name}
                placeholder="Sin tope"
                defaultValue={
                    policy === null ? '' : (field.value(policy) ?? '')
                }
                aria-describedby={`${field.id}-hint`}
                aria-invalid={errors[field.name] !== undefined || undefined}
            />
            <p
                id={`${field.id}-hint`}
                className="text-caption text-muted-foreground"
            >
                {field.hint}
            </p>
            <InputError message={errors[field.name]} />
        </div>
    ));
}
