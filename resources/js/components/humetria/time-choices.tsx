import { useState } from 'react';
import type { KeyboardEvent } from 'react';
import type { TimeChoice, TimeChoiceGroup } from '@/lib/time-grid';
import { cn } from '@/lib/utils';

const rows = { 3: 'grid-cols-3', 6: 'grid-cols-6' };

type Props = {
    /** Names the choices in `data-pick`: `hour-18`, `minute-55`. */
    kind: 'hour' | 'minute';
    groups: TimeChoiceGroup[];
    selected: number | undefined;
    /** The choice the keyboard lands on when none is selected. */
    start: number;
    disabled?: boolean;
    columns?: keyof typeof rows;
    onPick: (value: number) => void;
};

/** The hours or the minutes of a time field as buttons of 44 px or more, in rows: one tab stop, the arrows walk. */
export default function TimeChoices({
    kind,
    groups,
    selected,
    start,
    disabled = false,
    columns = 6,
    onPick,
}: Props) {
    const [active, setActive] = useState<number | undefined>(undefined);
    const values = groups.flatMap((group) =>
        group.choices.map((choice) => choice.value),
    );
    const target =
        [active, selected].find(
            (value) => value !== undefined && values.includes(value),
        ) ?? start;
    const walk = (event: KeyboardEvent<HTMLDivElement>) => {
        const steps: Record<string, number> = {
            ArrowLeft: -1,
            ArrowRight: 1,
            ArrowUp: -columns,
            ArrowDown: columns,
        };
        const step = steps[event.key];

        if (step === undefined) {
            return;
        }

        event.preventDefault();
        const next = values[values.indexOf(target) + step];

        event.currentTarget
            .querySelector<HTMLElement>(`[data-pick="${kind}-${next}"]`)
            ?.focus();
    };
    const button = ({ value, text, note }: TimeChoice) => (
        <button
            key={value}
            type="button"
            data-pick={`${kind}-${value}`}
            tabIndex={value === target ? 0 : -1}
            disabled={disabled}
            aria-pressed={value === selected}
            aria-label={note === undefined ? `${text} minutos` : undefined}
            onFocus={() => setActive(value)}
            onClick={() => onPick(value)}
            className={cn(
                'group flex min-h-11 flex-col items-center justify-center rounded-md border text-base leading-tight font-medium tabular-nums',
                'transition-[color,background-color] duration-fast ease-out hover:bg-accent disabled:pointer-events-none disabled:opacity-50',
                'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
                'aria-pressed:border-primary aria-pressed:bg-primary aria-pressed:text-primary-foreground aria-pressed:hover:bg-primary',
                note !== undefined && 'min-h-12',
            )}
        >
            {text}{' '}
            {note !== undefined && (
                <span className="text-caption whitespace-nowrap text-muted-foreground group-aria-pressed:text-primary-foreground">
                    {note}
                </span>
            )}
        </button>
    );

    return (
        <div className="grid content-start gap-3" onKeyDown={walk}>
            {groups.map(({ title, choices }) => (
                <div key={title} role="group" aria-label={title}>
                    <p aria-hidden className="mb-1.5 text-sm font-medium">
                        {title}
                    </p>
                    <div className={cn('grid gap-1', rows[columns])}>
                        {choices.map(button)}
                    </div>
                </div>
            ))}
        </div>
    );
}
