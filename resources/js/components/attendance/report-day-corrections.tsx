import { ChevronRight } from 'lucide-react';
import {
    askedBy,
    correctionsSummary,
    groupCorrections,
} from '@/lib/attendance/report-corrections';
import type { ReportCorrection } from '@/types';

/**
 * A day's corrections, folded: how many and who asked; on opening, grouped by who asked and why, so a reason given for
 * several changes is read once. The printed report lists them all apart.
 */
export default function ReportDayCorrections({
    corrections,
}: {
    corrections: ReportCorrection[];
}) {
    return (
        <details className="group">
            <summary className="flex min-h-11 cursor-pointer list-none items-center gap-1 font-medium [&::-webkit-details-marker]:hidden">
                <ChevronRight
                    aria-hidden
                    className="size-4 shrink-0 transition-transform group-open:rotate-90"
                />
                {correctionsSummary(corrections)}
            </summary>
            <ul className="flex flex-col">
                {groupCorrections(corrections).map((group) => (
                    <li
                        key={`${group.requested} ${group.reason}`}
                        className="grid gap-x-6 gap-y-1 border-t py-2 pl-5 md:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]"
                    >
                        <div className="break-words">
                            <span className="block text-caption text-muted-foreground first-letter:uppercase">
                                {askedBy(group.requested)}
                            </span>
                            «{group.reason}»
                        </div>
                        <ul className="tabular-nums">
                            {group.changes.map((change, index) => (
                                <li key={`${index} ${change}`}>{change}</li>
                            ))}
                        </ul>
                    </li>
                ))}
            </ul>
        </details>
    );
}
