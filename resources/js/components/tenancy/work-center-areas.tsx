import ChosenChip from '@/components/humetria/chosen-chip';
import type { WorkCenterRow } from '@/types';

/** The largest areas of a work center with their people, and how many more it has. Nothing while nobody works there. */
export default function WorkCenterAreas({
    workCenter,
}: {
    workCenter: WorkCenterRow;
}) {
    if (workCenter.areas.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-col gap-2">
            <h3 className="text-caption text-muted-foreground">Áreas</h3>
            <ul className="flex flex-wrap gap-1.5">
                {workCenter.areas.map((area) => (
                    <ChosenChip
                        key={area.name}
                        label={`${area.name} · ${area.employees}`}
                    />
                ))}
                {workCenter.more_areas > 0 && (
                    <ChosenChip
                        label={
                            workCenter.more_areas === 1
                                ? '1 área más'
                                : `${workCenter.more_areas} áreas más`
                        }
                    />
                )}
            </ul>
        </div>
    );
}
