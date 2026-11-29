import { Plus } from 'lucide-react';
import { useState } from 'react';
import FormSheet from '@/components/humetria/form-sheet';
import MeasureFollowUpFields from '@/components/seating/measure-follow-up-fields';
import MeasureNewFields from '@/components/seating/measure-new-fields';
import { Button } from '@/components/ui/button';
import { SheetTrigger } from '@/components/ui/sheet';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { store, update } from '@/routes/tenant/seating/measures';
import type { MeasureEditing, SeatOption } from '@/types';

/**
 * Registers a measure (kind and what it is for) or follows one up (status, owner, due date, evidence), in the side panel. A
 * new one opens from its button; the one followed up (`?edit=`) opens by itself, without a button.
 */
export default function MeasureForm({
    workCenterId,
    editing,
    kinds,
    statuses,
    owners,
}: {
    workCenterId: string;
    editing: MeasureEditing | null;
    kinds: SeatOption[];
    statuses: SeatOption[];
    owners: SeatOption[];
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(editing !== null);

    return (
        <FormSheet
            open={open}
            onOpenChange={setOpen}
            title={
                editing === null
                    ? 'Registrar una medida'
                    : `Dar seguimiento: ${editing.kindLabel}`
            }
            description="Nada se borra: una medida se cancela y queda en el historial."
            form={
                editing === null
                    ? store.form([tenantSlug, workCenterId])
                    : update.form([tenantSlug, editing.id])
            }
            submit={
                editing === null ? 'Registrar medida' : 'Guardar seguimiento'
            }
            {...(editing === null
                ? {
                      trigger: (
                          <SheetTrigger asChild>
                              <Button>
                                  <Plus aria-hidden />
                                  Registrar medida
                              </Button>
                          </SheetTrigger>
                      ),
                  }
                : {})}
        >
            {(errors) => (
                <>
                    {editing === null && (
                        <MeasureNewFields
                            workCenterId={workCenterId}
                            kinds={kinds}
                            errors={errors}
                        />
                    )}
                    <MeasureFollowUpFields
                        editing={editing}
                        statuses={statuses}
                        owners={owners}
                        errors={errors}
                    />
                </>
            )}
        </FormSheet>
    );
}
