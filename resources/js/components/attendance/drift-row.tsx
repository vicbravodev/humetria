import { useState } from 'react';
import ScheduleDialog from '@/components/attendance/schedule-dialog';
import Initials from '@/components/humetria/initials';
import { Button } from '@/components/ui/button';
import { TableCell, TableRow } from '@/components/ui/table';
import { differenceText } from '@/lib/attendance/schedule-drift';
import { duration } from '@/lib/attendance/week-text';
import type { SchedulePerson, WeeklyMaximum } from '@/types';

/**
 * A person whose schedule no longer says how they work: what it sets a day, what they worked on average the last 4 weeks
 * and how far apart, over the days measured; whoever sets schedules opens theirs from here.
 */
export default function DriftRow({
    person,
    weeklyMaximum,
    today,
    canManage,
}: {
    person: SchedulePerson;
    weeklyMaximum: WeeklyMaximum;
    today: string;
    canManage: boolean;
}) {
    const [editing, setEditing] = useState(false);
    const drift = person.drift ?? null;

    return (
        <TableRow>
            <TableCell className="whitespace-normal max-md:w-full">
                <div className="flex items-center gap-3">
                    <Initials name={person.name} />
                    <div className="flex min-w-0 flex-col">
                        <span className="font-medium">{person.name}</span>
                        <span className="text-caption text-muted-foreground">
                            {person.jobTitle} · {person.center}
                        </span>
                    </div>
                </div>
            </TableCell>
            <TableCell className="tabular-nums">
                <span className="text-muted-foreground md:hidden">
                    Pactado en promedio{' '}
                </span>
                <span className="ph-mask">
                    {drift === null ? '—' : duration(drift.planned)}
                </span>
            </TableCell>
            <TableCell className="tabular-nums">
                <span className="text-muted-foreground md:hidden">
                    Trabaja{' '}
                </span>
                <span className="ph-mask">
                    {drift === null ? '—' : duration(drift.worked)}
                </span>
            </TableCell>
            <TableCell className="whitespace-normal">
                {drift !== null && (
                    <span className="ph-mask flex flex-col">
                        <span className="font-semibold tabular-nums">
                            {differenceText(drift.difference)}
                        </span>
                        <span className="text-sm text-muted-foreground">
                            {`En ${drift.days} días medidos`}
                        </span>
                    </span>
                )}
            </TableCell>
            {canManage && (
                <TableCell className="text-right">
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setEditing(true)}
                    >
                        Revisar horario
                    </Button>
                    {editing && (
                        <ScheduleDialog
                            open={editing}
                            onOpenChange={setEditing}
                            people={[person]}
                            weeklyMaximum={weeklyMaximum}
                            today={today}
                        />
                    )}
                </TableCell>
            )}
        </TableRow>
    );
}
