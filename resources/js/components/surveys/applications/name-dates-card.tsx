import DateRangePicker from '@/components/humetria/date-range-picker';
import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { NewApplicationForm } from '@/hooks/use-new-application';

/** «Nombre y fechas»: what RH calls it, how many people it expects and the days it takes answers. */
export default function NameDatesCard({
    form,
    today,
}: {
    form: NewApplicationForm;
    today: string;
}) {
    const { state, change, errors } = form;

    return (
        <section
            className="flex flex-col gap-4 card p-5 sm:p-6"
            aria-labelledby="nombre"
        >
            <h2 id="nombre" className="text-lg font-semibold">
                Nombre y fechas
            </h2>
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <div className="flex flex-col gap-2">
                    <Label htmlFor="app-name">Nombre de la aplicación</Label>
                    <Input
                        id="app-name"
                        value={state.name}
                        maxLength={120}
                        aria-invalid={
                            errors['name'] === undefined ? undefined : true
                        }
                        placeholder="Por ejemplo: Seguridad en almacén · 3 dic"
                        onChange={(event) =>
                            change({ name: event.target.value })
                        }
                    />
                    <InputError message={errors['name']} />
                    <p className="text-sm text-muted-foreground">
                        Solo lo ve RH. Quien contesta ve el nombre de la
                        encuesta.
                    </p>
                </div>
                <div className="flex flex-col gap-2">
                    <Label htmlFor="app-expected">
                        Personas esperadas (opcional)
                    </Label>
                    <Input
                        id="app-expected"
                        type="number"
                        inputMode="numeric"
                        min={1}
                        value={state.expected}
                        aria-invalid={
                            errors['expected_count'] === undefined
                                ? undefined
                                : true
                        }
                        onChange={(event) =>
                            change({ expected: event.target.value })
                        }
                    />
                    <InputError message={errors['expected_count']} />
                    <p className="text-sm text-muted-foreground">
                        Por ejemplo, las inscritas al curso. Sirve para ver el
                        avance de las respuestas; no cambia el mínimo por grupo.
                    </p>
                </div>
                <div className="flex flex-col gap-2">
                    <DateRangePicker
                        id="app-dates"
                        label="Abre y cierra"
                        value={state.dates}
                        min={today}
                        onChange={(dates) => change({ dates })}
                    />
                    <InputError
                        message={errors['opens_on'] ?? errors['closes_on']}
                    />
                    <p className="text-sm text-muted-foreground">
                        De las 0:00 del primer día a las 23:59 del último, hora
                        del centro de México. Puedes extender el cierre; no se
                        reabre.
                    </p>
                </div>
            </div>
        </section>
    );
}
