import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { store, update } from '@/routes/tenant/recruitment/settings/catalogs';
import type { RecruitmentCatalog, RecruitmentCatalogEntry } from '@/types';

/** A rejection reason or a source: a new one, or the one being renamed. */
export default function SettingsEntryDialog({
    open,
    onOpenChange,
    catalog,
    entry,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    catalog: { key: RecruitmentCatalog; add: string };
    /** The entry being renamed; null for a new one. */
    entry: RecruitmentCatalogEntry | null;
}) {
    const tenantSlug = useTenantSlug();
    const id = `${catalog.key}-name`;

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={entry === null ? catalog.add : 'Cambiar el nombre'}
            description="Las postulaciones que ya lo usan muestran el nombre nuevo."
            form={
                entry === null
                    ? store.form({ tenant: tenantSlug, catalog: catalog.key })
                    : update.form({
                          tenant: tenantSlug,
                          catalog: catalog.key,
                          entry: entry.id,
                      })
            }
            submit="Guardar"
        >
            {(errors) => (
                <div className="grid gap-2">
                    <Label htmlFor={id}>Nombre</Label>
                    <Input
                        id={id}
                        name="name"
                        maxLength={120}
                        defaultValue={entry?.name}
                        aria-invalid={errors['name'] !== undefined || undefined}
                    />
                    <InputError message={errors['name']} />
                </div>
            )}
        </FormDialog>
    );
}
