import { stepNumberClass } from '@/lib/step-number';
import type { StepSize, StepTone } from '@/lib/step-number';

/**
 * The place of a step in a list, as a number in its circle: accent by default; `current` the step that comes now,
 * `pending` the ones after it, `risk` and `ok` a finding that asks for care or that holds. Large for a screen read from
 * across a room (the kiosk), small inside a dense row. The number is read with the list, so the circle is hidden from
 * screen readers.
 */
export default function StepNumber({
    number,
    tone = 'accent',
    size = 'md',
}: {
    number: number;
    tone?: StepTone;
    size?: StepSize;
}) {
    return (
        <span
            aria-hidden
            data-slot="step-number"
            className={stepNumberClass(tone, size)}
        >
            {number}
        </span>
    );
}
