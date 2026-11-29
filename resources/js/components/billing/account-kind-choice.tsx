import OptionCardGroup from '@/components/humetria/option-card-group';

const KINDS = [
    {
        value: 'direct',
        label: 'Directa',
        hint: 'Una empresa que paga por sí misma o por su grupo.',
    },
    {
        value: 'consultant',
        label: 'Consultor',
        hint: 'Paga las empresas de sus clientes, con tarifa de canal.',
    },
];

/** Who pays: chosen when the account is created, and read-only after, since its prices depend on it. */
export default function AccountKindChoice({
    error,
}: {
    error: string | undefined;
}) {
    return (
        <OptionCardGroup
            name="kind"
            legend="Tipo de cuenta"
            columns={2}
            options={KINDS}
            defaultValue="direct"
            error={error}
        />
    );
}
