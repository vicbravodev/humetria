import { Plus } from 'lucide-react';
import { useState } from 'react';
import FormSheet from '@/components/humetria/form-sheet';
import SeatFeaturesFields from '@/components/seating/seat-features-fields';
import SeatStatusFields from '@/components/seating/seat-status-fields';
import SeatWhereFields from '@/components/seating/seat-where-fields';
import { Button } from '@/components/ui/button';
import { SheetTrigger } from '@/components/ui/sheet';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { store, update } from '@/routes/tenant/seating/seats';
import type { SeatEditing, SeatFeatureOption, SeatOption } from '@/types';

/**
 * The form of a seat in the side panel (pantallas: Empleados-Alta), with the inventory behind it. A new one opens from its
 * button; the one being edited (`?edit=`) opens by itself, without a button.
 */
export default function SeatForm({
    workCenterId,
    seat,
    kinds,
    uses,
    conditions,
    features,
}: {
    workCenterId: string;
    seat: SeatEditing | null;
    kinds: SeatOption[];
    uses: SeatOption[];
    conditions: SeatOption[];
    features: SeatFeatureOption[];
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(seat !== null);

    return (
        <FormSheet
            open={open}
            onOpenChange={setOpen}
            title={seat === null ? 'Registrar asiento' : 'Editar asiento'}
            description="Un renglón del inventario: el asiento, dónde está, sus características y su estado."
            form={
                seat === null
                    ? store.form([tenantSlug, workCenterId])
                    : update.form([tenantSlug, seat.id])
            }
            submit={seat === null ? 'Registrar asiento' : 'Guardar cambios'}
            {...(seat === null
                ? {
                      trigger: (
                          <SheetTrigger asChild>
                              <Button>
                                  <Plus aria-hidden />
                                  Registrar asiento
                              </Button>
                          </SheetTrigger>
                      ),
                  }
                : {})}
        >
            {(errors) => (
                <>
                    <SeatWhereFields
                        workCenterId={workCenterId}
                        seat={seat}
                        kinds={kinds}
                        uses={uses}
                        errors={errors}
                    />
                    <SeatFeaturesFields seat={seat} features={features} />
                    <SeatStatusFields
                        seat={seat}
                        conditions={conditions}
                        errors={errors}
                    />
                </>
            )}
        </FormSheet>
    );
}
