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
import { cn } from '@/lib/utils';

/**
 * An hour and then its minutes, by touch or with the keyboard, on the 24-hour clock with am and pm said. `wide`, for a
 * computer, sets the minutes beside the hours so the whole of it shows without scrolling.
 */
export default function TimeGrid({
    value,
    wide = false,
    onPick,
}: {
    value: string;
    wide?: boolean;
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
        <div
            data-slot="time-grid"
            className={cn(
                'grid gap-3',
                wide ? 'w-[28.5rem] grid-cols-[18rem_1fr]' : 'w-full max-w-80',
            )}
        >
            <TimeChoices
                kind="hour"
                groups={hourGroups}
                selected={time?.hours}
                start={8}
                onPick={(hours) => onPick(pickHour(value, hours))}
            />
            <div className="grid content-start gap-3">
                <TimeChoices
                    kind="minute"
                    columns={wide ? 3 : 6}
                    groups={minuteGroups}
                    selected={time?.minutes}
                    start={0}
                    disabled={waiting}
                    onPick={(minutes) => onPick(pickMinute(value, minutes))}
                />
                <div
                    className={cn(
                        'flex items-center justify-center',
                        wide ? 'gap-0.5' : 'gap-3',
                    )}
                >
                    {nudge('Un minuto menos', -1, Minus)}
                    <output className="ph-mask min-w-14 text-center text-lg font-semibold whitespace-nowrap tabular-nums">
                        {value.slice(3) || '--'} min
                    </output>
                    {nudge('Un minuto más', 1, Plus)}
                </div>
            </div>
        </div>
    );
}
