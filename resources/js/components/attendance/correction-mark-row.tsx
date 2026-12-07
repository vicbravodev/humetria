import SegmentedControl from '@/components/humetria/segmented-control';
import { clockOf } from '@/lib/attendance/correction-blocks';
import { markName } from '@/lib/attendance/next-step';
import type { CorrectionItem } from '@/types';

/** One mark asked: its name, the time it has, the time asked and, for whoever resolves, approve or reject. */
export default function CorrectionMarkRow({
    item,
    misfit,
    approved,
    onChange,
}: {
    item: CorrectionItem;
    misfit: boolean;
    approved: boolean;
    onChange: ((approved: boolean) => void) | null;
}) {
    const name = markName(item.type);

    return (
        <li className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-2 px-5 py-3 @2xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1fr)_14rem]">
            <strong className="font-medium">{name}</strong>
            <span className="hidden text-muted-foreground tabular-nums @2xl:inline">
                {item.previousAt === null
                    ? `Sin ${name.toLowerCase()}`
                    : clockOf(item.previousAt)}
            </span>
            <span className="font-medium tabular-nums">
                <span className="font-normal text-muted-foreground @2xl:hidden">
                    {item.previousAt === null
                        ? 'agrega '
                        : `${clockOf(item.previousAt)} → `}
                </span>
                {clockOf(item.requestedAt)}
                {misfit && (
                    <span className="block text-caption text-warning-foreground">
                        No cuadra
                    </span>
                )}
            </span>
            {onChange !== null && (
                <div className="col-span-2 @2xl:col-span-1">
                    <SegmentedControl
                        label={`${name}: aprobar o rechazar`}
                        options={[
                            { value: 'approve', label: 'Aprobar' },
                            { value: 'reject', label: 'Rechazar' },
                        ]}
                        value={approved ? 'approve' : 'reject'}
                        onChange={(value) => onChange(value === 'approve')}
                    />
                </div>
            )}
        </li>
    );
}
