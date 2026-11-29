import OptionCardGroup from '@/components/humetria/option-card-group';
import { areaChoices } from '@/lib/action-form';
import type { AreaOption } from '@/types';

/**
 * The areas an action can be for: only those Results shows (the minimum of questionnaires per group applies), each with how
 * many of its questionnaires are in Medio or more for this row, which is what Resultados shows when filtered by that area.
 */
export default function AreaChecklist({
    areas,
    itemId,
    selected,
    error,
}: {
    areas: AreaOption[];
    itemId: string;
    selected: string[];
    error: string | undefined;
}) {
    const choices = areaChoices(areas, itemId);

    if (choices.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                Ninguna área se muestra todavía: con pocos cuestionarios por
                área, Resultados no las separa. Elige «Todo el centro».
            </p>
        );
    }

    return (
        <OptionCardGroup
            type="checkbox"
            name="area_ids[]"
            legend="Áreas"
            options={choices.map((area) => ({
                value: area.id,
                label: area.name,
                hint: area.hint,
            }))}
            defaultValue={selected}
            error={error}
        />
    );
}
