import { Clock } from 'lucide-react';
import TimeGrid from '@/components/humetria/time-grid';
import { InputGroup } from '@/components/ui/input-group';
import { PickerButton, PickerText } from '@/components/ui/picker';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import type { useTimeField } from '@/hooks/use-time-field';

type Props = {
    time: ReturnType<typeof useTimeField>;
    /** Names the grid. */
    title: string;
    id: string;
    name: string | undefined;
    required: boolean;
    invalid: boolean;
    /** The page's description, the time in words and why the text is not taken, in that order; the last only shows then. */
    describedBy: [string | undefined, string | undefined, string];
};

/** The box of a time field, its text and its clock, and on a computer the grid under them. */
export default function TimePickerBox({
    time,
    title,
    name,
    invalid,
    describedBy: [pages, reading, problemId],
    ...input
}: Props) {
    const { value, field, popover, mobile, keys, problem } = time;
    const { boxRef, textRef } = popover;
    const described = [pages, reading, problem && problemId];

    return (
        <Popover open={popover.open && !mobile} onOpenChange={popover.setOpen}>
            <InputGroup ref={boxRef}>
                <PickerText
                    {...input}
                    {...(name === undefined ? {} : { name })}
                    invalid={invalid || problem !== undefined}
                    describedBy={described.filter(Boolean).join(' ')}
                    ref={textRef}
                    field={field}
                    placeholder="hh:mm"
                    inputMode="numeric"
                    readOnly={mobile}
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
                aria-label={title}
                className="max-h-(--radix-popover-content-available-height) w-fit overflow-y-auto"
                {...popover.contentProps}
            >
                <TimeGrid value={value} onPick={field.pick} wide />
            </PopoverContent>
        </Popover>
    );
}
