import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import OptionCard from '@/components/humetria/option-card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/**
 * The months between applications of Section II (criterio C-14): the usual periods as option cards, or "Otro" with
 * its own number. What is sent is always `period_months`.
 */
export default function ReviewPeriodField({
    presets,
    max,
    defaultMonths,
    error,
}: {
    presets: number[];
    max: number;
    defaultMonths: number;
    error: string | undefined;
}) {
    const [custom, setCustom] = useState(!presets.includes(defaultMonths));
    const [months, setMonths] = useState(String(defaultMonths));

    return (
        <fieldset
            className="flex flex-col gap-3"
            aria-describedby={error === undefined ? undefined : 'period-error'}
        >
            <legend className="sr-only">Periodicidad de la Sección II</legend>
            <input type="hidden" name="period_months" value={months} />
            <div className="flex flex-wrap items-stretch gap-2.5">
                {presets.map((preset) => (
                    <OptionCard
                        key={preset}
                        name="period_choice"
                        value={preset}
                        checked={!custom && months === String(preset)}
                        onChange={() => {
                            setCustom(false);
                            setMonths(String(preset));
                        }}
                        className="min-h-12 flex-[1_1_120px] font-medium"
                    >
                        {preset} meses
                    </OptionCard>
                ))}
                <OptionCard
                    name="period_choice"
                    value="other"
                    checked={custom}
                    onChange={() => setCustom(true)}
                    className="min-h-12 flex-[1_1_120px] font-medium"
                >
                    Otro
                </OptionCard>
            </div>
            {custom && (
                <div className="grid max-w-60 gap-2">
                    <Label htmlFor="period-custom">Cada cuántos meses</Label>
                    <Input
                        id="period-custom"
                        type="number"
                        inputMode="numeric"
                        min={1}
                        max={max}
                        step={1}
                        value={months}
                        onChange={(event) => setMonths(event.target.value)}
                        aria-invalid={error === undefined ? undefined : true}
                    />
                </div>
            )}
            <InputError id="period-error" message={error} />
        </fieldset>
    );
}
