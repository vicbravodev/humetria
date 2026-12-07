import TimePickerBox from '@/components/humetria/time-picker-box';
import TimePickerSheet from '@/components/humetria/time-picker-sheet';
import { PickerProblem } from '@/components/ui/picker';
import { useTimeField } from '@/hooks/use-time-field';
import type { TimeFieldProps } from '@/hooks/use-time-field';
import { sayTime } from '@/lib/time-text';
import { cn } from '@/lib/utils';

type Props = TimeFieldProps & {
    id: string;
    /**
     * The form field, on the text itself: leaving the field (or Enter) writes it as HH:mm before the form is sent.
     * Without it the page sends the time its own way.
     */
    name?: string;
    invalid?: boolean;
    describedBy?: string | undefined;
    required?: boolean;
    className?: string;
    /** Names the grid and heads the phone's sheet: what the time is of. */
    prompt?: string;
};

const titles = { tu: 'Elige una hora', usted: 'Elija una hora' };

/**
 * A time of day on a 24-hour clock, typed ("7:30", "730", "7", "7:30 pm"… all come out as HH:mm when the field is
 * left) or picked from a grid of hours and minutes. Under it the time is said in words. The arrow keys move it a quarter
 * of an hour; Alt and the arrow down, or the clock, go into the grid. On a phone the grid comes up as a sheet from the
 * bottom, where the time can also be typed.
 */
export default function TimePicker({
    id,
    name,
    invalid = false,
    describedBy,
    required = false,
    className,
    prompt,
    voice = 'tu',
    ...props
}: Props) {
    const time = useTimeField({ ...props, voice });
    const { value, field, popover, mobile, problem } = time;
    const problemId = `${id}-problem`;
    const said = sayTime(value);
    const readingId = `${id}-reading`;
    const title = prompt ?? titles[voice];

    return (
        <div
            data-slot="time-picker"
            className={cn('grid min-w-0 gap-1.5', className)}
        >
            <TimePickerBox
                time={time}
                title={title}
                id={id}
                name={name}
                required={required}
                invalid={invalid}
                describedBy={[describedBy, said && readingId, problemId]}
            />
            {said !== undefined && (
                <p
                    id={readingId}
                    className="ph-mask text-sm text-muted-foreground"
                >
                    {said}
                </p>
            )}
            <PickerProblem id={problemId} message={problem} />
            {mobile && (
                <TimePickerSheet
                    id={id}
                    title={title}
                    voice={voice}
                    open={popover.open}
                    onOpenChange={popover.setOpen}
                    value={value}
                    onPick={field.pick}
                    required={required}
                />
            )}
        </div>
    );
}
