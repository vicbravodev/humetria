import { FileText } from 'lucide-react';
import SettingRow from '@/components/humetria/setting-row';
import OptionCardGroup from '@/components/humetria/option-card-group';
import type { DocumentKindOption } from '@/types';

/** Step 1: which document of the norm this PDF is. */
export default function DocumentKindField({
    kinds,
    chosen,
    onChoose,
    error,
}: {
    kinds: DocumentKindOption[];
    chosen: string;
    onChoose: (kind: string) => void;
    error: string | undefined;
}) {
    return (
        <SettingRow
            icon={FileText}
            title="Paso 1 · Tipo de documento"
            description="Elige cuál documento de la norma vas a subir."
        >
            <OptionCardGroup
                name="kind"
                legend="Tipo de documento"
                legendHidden
                columns={2}
                options={kinds.map((kind) => ({
                    value: kind.value,
                    label: kind.label,
                    hint:
                        kind.numeral === null
                            ? undefined
                            : `Numeral ${kind.numeral}`,
                }))}
                value={chosen}
                onChange={onChoose}
                error={error}
            />
        </SettingRow>
    );
}
