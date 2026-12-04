import { Clock } from 'lucide-react';
import TimeGrid from '@/components/humetria/time-grid';
import { InputGroup } from '@/components/ui/input-group';
import {
    PickerButton,
    PickerProblem,
    PickerText,
} from '@/components/ui/picker';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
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
};

/**
 * A time of day on a 24-hour clock, typed ("7:30", "730", "7", "7:30 pm"… all come out as HH:mm when the field is
 * left) or picked from a grid of hours and minutes. Under it the time is said in words. The arrow keys move it a quarter
 * of an hour; Alt and the arrow down, or the clock, go into the grid.
 */
export default function TimePicker({
    id,
    name,
    invalid = false,
    describedBy,
    required = false,
    className,
    ...props
}: Props) {
    const { value, field, popover, mobile, problem, keys } =
        useTimeField(props);
    const { boxRef, textRef } = popover;
    const problemId = `${id}-problem`;
    const said = sayTime(value);
    const readingId = `${id}-reading`;

    return (
        <div
            data-slot="time-picker"
            className={cn('grid min-w-0 gap-1.5', className)}
        >
            <Popover
                open={popover.open && !mobile}
                onOpenChange={popover.setOpen}
            >
                <InputGroup ref={boxRef}>
                    <PickerText
                        id={id}
                        ref={textRef}
                        {...(name === undefined ? {} : { name })}
                        field={field}
                        placeholder="hh:mm"
                        inputMode="numeric"
                        required={required}
                        invalid={invalid || problem !== undefined}
                        describedBy={[
                            describedBy,
                            said && readingId,
                            problem && problemId,
                        ]
                            .filter(Boolean)
                            .join(' ')}
                        onClick={popover.openFromField}
                        onKeyDown={keys}
                    />
                    <PopoverTrigger asChild>
                        <PickerButton
                            label="Abrir las horas"
                            icon={<Clock aria-hidden className="size-5" />}
                            onClick={popover.openFromButton}
                        />
                    </PopoverTrigger>
                </InputGroup>
                <PopoverContent
                    align="end"
                    aria-label="Elige una hora"
                    className="max-h-(--radix-popover-content-available-height) w-fit overflow-y-auto"
                    {...popover.contentProps}
                >
                    <TimeGrid value={value} onPick={field.pick} />
                </PopoverContent>
            </Popover>
            {said !== undefined && (
                <p id={readingId} className="text-sm text-muted-foreground">
                    {said}
                </p>
            )}
            <PickerProblem id={problemId} message={problem} />
        </div>
    );
}
