import { restLabel } from '@/lib/attendance/person';
import type { PersonDay } from '@/types';

/** The rest days without marks of the week, together in one row: a rest day with marks has its own. */
export default function PersonRestRow({ days }: { days: PersonDay[] }) {
    return (
        <div className="flex flex-wrap items-baseline gap-x-2 gap-y-1 border-t px-4 py-3 text-sm md:px-5">
            <span className="font-medium">{restLabel(days)}</span>
            <span className="text-muted-foreground">
                · descanso, sin marcas
            </span>
        </div>
    );
}
