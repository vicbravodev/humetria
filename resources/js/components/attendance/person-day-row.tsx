import { ChevronDown } from 'lucide-react';
import DayTrack from '@/components/attendance/day-track';
import EvidenceTally from '@/components/attendance/evidence-tally';
import PersonDayDetail from '@/components/attendance/person-day-detail';
import PersonDayFigures from '@/components/attendance/person-day-figures';
import type { TrackWindow } from '@/lib/attendance/day-track';
import {
    PERSON_DAY_GRID,
    personTrack,
    plannedStart,
    qrTally,
    zoneTally,
} from '@/lib/attendance/person';
import { shortDay } from '@/lib/attendance/report-week';
import { dayTitle } from '@/lib/attendance/week-text';
import { cn } from '@/lib/utils';
import type { AttendancePersonProps, PersonDay } from '@/types';

/**
 * One day of the week (board Persona): the whole row opens the day under it (one open at a time); the line of the day
 * keeps its own tooltips above that, and its evidence says how many marks read the code and fell in the zone.
 */
export default function PersonDayRow({
    day,
    asked,
    window,
    open,
    onToggle,
    person,
}: {
    day: PersonDay;
    /** What waits for RH that day, in words; null with nothing. */
    asked: string | null;
    window: TrackWindow;
    open: boolean;
    onToggle: () => void;
    person: AttendancePersonProps['person'] & { canManage: boolean };
}) {
    const title = dayTitle(day.date);
    const marked = day.marks.length > 0;

    return (
        <div className={cn('border-t', open && 'bg-accent')}>
            <div
                className={cn(
                    'relative grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-1 px-4 py-3 md:gap-x-6 md:px-5',
                    PERSON_DAY_GRID,
                )}
            >
                <button
                    type="button"
                    aria-expanded={open}
                    aria-controls={`day-${day.date}`}
                    aria-label={`${open ? 'Cerrar' : 'Abrir'} el ${title.toLowerCase()}`}
                    onClick={onToggle}
                    className="flex min-h-11 items-center gap-2 rounded-md text-left after:absolute after:inset-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                >
                    <ChevronDown
                        aria-hidden
                        className={cn(
                            'size-4 shrink-0 text-muted-foreground transition-transform duration-base',
                            open && 'rotate-180',
                        )}
                    />
                    <span className="flex flex-col">
                        <span className="font-medium">
                            {shortDay(day.date)}
                        </span>
                        <span className="text-caption text-muted-foreground">
                            {plannedStart(day) ??
                                (day.restDay ? 'Descanso' : '')}
                        </span>
                    </span>
                </button>
                <PersonDayFigures
                    day={day}
                    part="range"
                    waits={asked !== null}
                    className="max-lg:col-span-2 max-lg:row-start-2 max-lg:pl-6"
                />
                <div className="relative z-10 hidden lg:block">
                    {marked && (
                        <DayTrack
                            day={personTrack(day)}
                            window={window}
                            label={title}
                        />
                    )}
                </div>
                <PersonDayFigures
                    day={day}
                    part="hours"
                    className="max-lg:col-start-2 max-lg:row-start-1"
                />
                {marked && (
                    <div className="col-span-full flex flex-row flex-wrap gap-x-4 gap-y-0.5 pl-6 xl:col-span-1 xl:flex-col xl:pl-0">
                        <EvidenceTally kind="qr" tally={qrTally(day.marks)} />
                        <EvidenceTally
                            kind="zone"
                            tally={zoneTally(day.marks)}
                        />
                    </div>
                )}
            </div>
            {open && (
                <div id={`day-${day.date}`}>
                    <PersonDayDetail
                        day={day}
                        asked={asked}
                        window={window}
                        person={person}
                    />
                </div>
            )}
        </div>
    );
}
