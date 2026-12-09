import ChoiceField from '@/components/humetria/choice-field';
import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { lunchHint } from '@/lib/attendance/schedule-lunch';
import type { LunchRule } from '@/types';

const RULES: { value: LunchRule; label: string }[] = [
    { value: 'continuous', label: 'Jornada continua' },
    { value: 'on_site', label: 'No puede salir' },
    { value: 'discontinuous', label: 'Jornada discontinua' },
];

/**
 * «Comida»: the minutes of lunch of each working day, apart from the hours, and how they count (criterio 2.6): the half
 * hour of a continuous day (art. 63), all of it when the person cannot leave (art. 64), none in a discontinuous day.
 */
export default function ScheduleLunchField({
    lunch,
    rule,
    onLunch,
    onRule,
    errors,
}: {
    lunch: string;
    rule: LunchRule;
    onLunch: (minutes: string) => void;
    onRule: (rule: LunchRule) => void;
    errors: Partial<Record<string, string>>;
}) {
    return (
        <div className="grid gap-3">
            <div className="grid gap-2">
                <Label htmlFor="schedule-lunch">Comida (minutos)</Label>
                <Input
                    id="schedule-lunch"
                    name="lunch_minutes"
                    type="number"
                    inputMode="numeric"
                    min={0}
                    max={240}
                    step={1}
                    className="w-36"
                    value={lunch}
                    onChange={(event) => onLunch(event.target.value)}
                    aria-describedby="schedule-lunch-hint"
                    aria-invalid={errors['lunch_minutes'] !== undefined}
                />
                <p
                    id="schedule-lunch-hint"
                    className="text-sm text-pretty text-muted-foreground"
                >
                    {lunchHint(lunch, rule)}
                </p>
                <InputError message={errors['lunch_minutes']} />
            </div>
            {lunch.trim() !== '' && (
                <div className="grid gap-2">
                    <ChoiceField
                        name="lunch_rule"
                        legend="Cómo cuenta la comida"
                        options={RULES}
                        value={rule}
                        onChange={onRule}
                        columns={3}
                        error={errors['lunch_rule']}
                    />
                    <p className="text-sm text-pretty text-muted-foreground">
                        Continua: la media hora de descanso cuenta como
                        trabajada, salga o no (art. 63). No puede salir: toda la
                        comida cuenta (art. 64). Discontinua: más de una hora
                        libre fuera del trabajo; no cuenta.
                    </p>
                </div>
            )}
        </div>
    );
}
