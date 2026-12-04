import { Minus, Plus } from 'lucide-react';
import TimeChoices from '@/components/humetria/time-choices';
import { PickerButton } from '@/components/ui/picker';
import {
    hourGroups,
    minuteGroups,
    nudgeMinute,
    pickHour,
    pickMinute,
} from '@/lib/time-grid';
import { timeParts } from '@/lib/time-text';

/** An hour and then its minutes, by touch or with the keyboard, on the 24-hour clock with a.m. and p.m. said. */
export default function TimeGrid({
    value,
    onPick,
}: {
    value: string;
    onPick: (value: string) => void;
}) {
    const time = timeParts(value);
    const waiting = time === undefined;
    const nudge = (label: string, by: number, Icon: typeof Plus) => (
        <PickerButton
            label={label}
            icon={<Icon aria-hidden className="size-4" />}
            disabled={waiting}
            onClick={() => onPick(nudgeMinute(value, by))}
            className="border disabled:pointer-events-none disabled:opacity-50"
        />
    );

    return (
        <div data-slot="time-grid" className="grid w-full max-w-80 gap-3">
            <TimeChoices
                kind="hour"
                groups={hourGroups}
                selected={time?.hours}
                start={8}
                onPick={(hours) => onPick(pickHour(value, hours))}
            />
            <TimeChoices
                kind="minute"
                groups={minuteGroups}
                selected={time?.minutes}
                start={0}
                disabled={waiting}
                onPick={(minutes) => onPick(pickMinute(value, minutes))}
            />
            <div className="flex items-center justify-center gap-3">
                {nudge('Un minuto menos', -1, Minus)}
                <output className="min-w-16 text-center text-lg font-semibold tabular-nums">
                    {value.slice(3) || '--'} min
                </output>
                {nudge('Un minuto más', 1, Plus)}
            </div>
        </div>
    );
}
