import { useState } from 'react';
import ExtraCenterChips from '@/components/attendance/extra-center-chips';
import Combobox from '@/components/humetria/combobox';
import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { SheetTrigger } from '@/components/ui/sheet';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    MAX_EXTRA_CENTERS,
    addExtraCenter,
    notBase,
} from '@/lib/attendance/person-centers';
import type { Option } from '@/lib/option-search';
import { serverSource } from '@/lib/server-options';
import { centers as saveCenters } from '@/routes/tenant/attendance/people';
import { options } from '@/routes/tenant/work-centers';

/**
 * «También marca en» (criterio 4.2): RH picks up to three centers, searched on the server, where the person may also mark
 * with that center's QR, zones and rules. Their week stays in their own center's report, at its hour.
 */
export default function PersonCentersSheet({
    person,
    center,
    base,
    current,
}: {
    person: { id: string; name: string };
    /** The name of the person's own center. */
    center: string;
    base: string;
    current: readonly Option[];
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);
    const [chosen, setChosen] = useState<Option[]>([...current]);
    const search = serverSource(options.url(tenantSlug));
    const source = {
        ...search,
        load: async (query: string, signal: AbortSignal) =>
            notBase(await search.load(query, signal), base, chosen),
    };

    return (
        <FormSheet
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                setChosen([...current]);
            }}
            title={`Dónde también marca ${person.name}`}
            description={`Hasta ${MAX_EXTRA_CENTERS} centros además de ${center}. Ahí valen el QR, las zonas y las reglas de ese centro; su semana sigue en el reporte de ${center}, a su hora.`}
            form={saveCenters.form({ tenant: tenantSlug, employee: person.id })}
            submit="Guardar centros"
            trigger={
                <SheetTrigger asChild>
                    <Button variant="outline">
                        {current.length === 0
                            ? 'Elegir centros'
                            : 'Cambiar centros'}
                    </Button>
                </SheetTrigger>
            }
        >
            {(errors) => (
                <div className="grid gap-3">
                    <Label htmlFor="person-centers-search">
                        Centros donde también marca ({chosen.length} de{' '}
                        {MAX_EXTRA_CENTERS})
                    </Label>
                    {chosen.length < MAX_EXTRA_CENTERS ? (
                        <Combobox
                            key={chosen.length}
                            id="person-centers-search"
                            name="center_search"
                            source={source}
                            placeholder="Busca y agrega un centro"
                            invalid={errors['centers'] !== undefined}
                            onChange={(option) =>
                                setChosen((now) =>
                                    addExtraCenter(now, option, base),
                                )
                            }
                        />
                    ) : (
                        <p
                            id="person-centers-search"
                            className="text-sm text-muted-foreground"
                        >
                            Ya tiene {MAX_EXTRA_CENTERS}: quita uno para elegir
                            otro.
                        </p>
                    )}
                    <ExtraCenterChips
                        centers={chosen}
                        onRemove={(value) =>
                            setChosen((now) =>
                                now.filter((one) => one.value !== value),
                            )
                        }
                    />
                    {chosen.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            Sin centros elegidos, solo marca en {center}.
                        </p>
                    )}
                    <InputError message={errors['centers']} />
                </div>
            )}
        </FormSheet>
    );
}
