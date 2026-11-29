import Combobox from '@/components/humetria/combobox';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import type { CareersOption } from '@/types';

/** «¿Dónde vio la vacante?»: the company's sources the public may pick; left empty, it counts as the careers page. */
export default function CareersApplySource({
    sources,
    error,
}: {
    sources: CareersOption[];
    error?: string | undefined;
}) {
    if (sources.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-col gap-2">
            <Label htmlFor="source_id">¿Dónde vio la vacante?</Label>
            <Combobox
                id="source_id"
                name="source_id"
                source={{ options: sources }}
                placeholder="Elija una opción"
                invalid={error !== undefined}
            />
            <InputError message={error} />
        </div>
    );
}
