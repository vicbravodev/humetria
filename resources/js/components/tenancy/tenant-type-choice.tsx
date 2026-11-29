import OptionCardGroup from '@/components/humetria/option-card-group';

const TYPES = [
    {
        value: 'company',
        label: 'Empresa',
        hint: 'Cumple las normas de RH y puede costear su contrato colectivo.',
    },
    {
        value: 'union',
        label: 'Sindicato',
        hint: 'Solo costea una propuesta de revisión de contrato colectivo.',
    },
];

/** The kind of account, chosen when it is created and read-only after. A company is chosen to begin with. */
export default function TenantTypeChoice({
    error,
}: {
    error: string | undefined;
}) {
    return (
        <OptionCardGroup
            name="type"
            legend="Tipo de cuenta"
            columns={2}
            options={TYPES}
            defaultValue="company"
            error={error}
        />
    );
}
