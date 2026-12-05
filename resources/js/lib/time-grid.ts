/*
 * What the grid of a time field offers and what a touch in it leaves in the field (HH:mm): the hours in two halves, each
 * said in the 24-hour clock the field keeps and in am or pm; the minutes five by five, and one by one to the exact.
 */
import { partOfDay, timeParts } from '@/lib/time-text';

export type TimeChoice = {
    value: number;
    text: string;
    /** What a screen reader calls it ("18 horas, 6 de la tarde"). */
    name: string;
    /** The same hour on a 12-hour clock ("6 pm"). */
    note?: string;
};

export type TimeChoiceGroup = { title: string; choices: TimeChoice[] };

const pad = (part: number): string => String(part).padStart(2, '0');

const hour = (value: number): TimeChoice => ({
    value,
    text: pad(value),
    name: `${pad(value)} horas, ${value % 12 || 12} ${partOfDay(value)}`,
    note: `${value % 12 || 12} ${value < 12 ? 'am' : 'pm'}`,
});

const run = (length: number, at: (index: number) => TimeChoice): TimeChoice[] =>
    Array.from({ length }, (_, index) => at(index));

export const hourGroups: TimeChoiceGroup[] = [
    { title: 'Antes del mediodía', choices: run(12, (index) => hour(index)) },
    {
        title: 'Del mediodía en adelante',
        choices: run(12, (index) => hour(index + 12)),
    },
];

export const minuteGroups: TimeChoiceGroup[] = [
    {
        title: 'Minutos',
        choices: run(12, (index) => ({
            value: index * 5,
            text: pad(index * 5),
            name: `${pad(index * 5)} minutos`,
        })),
    },
];

/** The field with another hour; a field without a time starts on the hour. */
export function pickHour(value: string, hours: number): string {
    return `${pad(hours)}:${pad(timeParts(value)?.minutes ?? 0)}`;
}

/** The field with other minutes; without an hour there is nothing to give them to. */
export function pickMinute(value: string, minutes: number): string {
    const time = timeParts(value);

    return time === undefined ? '' : `${pad(time.hours)}:${pad(minutes)}`;
}

/** The field some minutes later or earlier, without leaving its hour. */
export function nudgeMinute(value: string, by: number): string {
    const time = timeParts(value);

    return time === undefined
        ? ''
        : pickMinute(value, (time.minutes + by + 60) % 60);
}
