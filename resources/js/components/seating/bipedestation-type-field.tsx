import OptionCardGroup from '@/components/humetria/option-card-group';
import type { TypeOption } from '@/types';

/** The type of bipedestación of Quinta C IX (static, dynamic, prolonged or a mix), one choice card each. */
export default function BipedestationTypeField({
    types,
    value,
    error,
}: {
    types: TypeOption[];
    value: string | undefined;
    error: string | undefined;
}) {
    return (
        <OptionCardGroup
            name="bipedestation_type"
            legend="Tipo de bipedestación"
            columns={2}
            options={types}
            defaultValue={value}
            error={error}
        />
    );
}
