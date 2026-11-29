import OptionCardGroup from '@/components/humetria/option-card-group';
import { modeHint } from '@/lib/engagement/pulse';
import type { PulseModeOption } from '@/types';

/** «¿Qué quieres mirar en este pulso?»: one radio per mode with what it looks at, the first chosen. */
export default function ModeOptions({
    modes,
    error,
}: {
    modes: PulseModeOption[];
    error: string | undefined;
}) {
    return (
        <OptionCardGroup
            name="mode"
            legend="¿Qué quieres mirar en este pulso?"
            options={modes.map((mode) => ({
                value: mode.value,
                label: mode.label,
                hint: modeHint(mode.value),
            }))}
            defaultValue={modes[0]?.value}
            error={error}
        />
    );
}
