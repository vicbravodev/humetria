import { router } from '@inertiajs/react';
import PillChoice from '@/components/humetria/pill-choice';
import type { SurveyCut } from '@/types';

type Choice = SurveyCut | 'all';

const OPTIONS: { value: Choice; label: string }[] = [
    { value: 'all', label: 'Toda la aplicación' },
    { value: 'work_center', label: 'Centro' },
    { value: 'area', label: 'Área' },
    { value: 'tenure_band', label: 'Antigüedad' },
];

/** One cut at a time of an anonymous application by roster: the page reads it again from the server with `?cut=`. */
export default function CutPicker({
    cut,
    url,
}: {
    cut: SurveyCut | null;
    url: (cut: SurveyCut | null) => string;
}) {
    return (
        <PillChoice
            name="cut"
            legend="Ver por"
            options={OPTIONS}
            value={cut ?? 'all'}
            onChange={(value) =>
                router.get(
                    url(value === 'all' ? null : value),
                    {},
                    { preserveScroll: true, preserveState: true },
                )
            }
        />
    );
}
