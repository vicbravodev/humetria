import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { store, update } from '@/routes/tenant/expenses/categories';
import type { ExpenseCategoryRow } from '@/types';

/** A category of expense: a new one or the one being changed, with the SAT keys that suggest it when a CFDI is read. */
export default function CategorySheet({
    open,
    onOpenChange,
    category,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The category being changed; null for a new one. */
    category: ExpenseCategoryRow | null;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            title={
                category === null ? 'Nueva categoría' : 'Cambiar la categoría'
            }
            description="Tu gente la elige en cada partida. Con las claves del SAT, se sugiere sola al subir una factura."
            form={
                category === null
                    ? store.form(tenantSlug)
                    : update.form({ tenant: tenantSlug, category: category.id })
            }
            submit="Guardar"
        >
            {(errors) => (
                <div className="grid gap-5">
                    <div className="grid gap-2">
                        <Label htmlFor="category-name">Nombre</Label>
                        <Input
                            id="category-name"
                            name="name"
                            maxLength={80}
                            defaultValue={category?.name}
                            aria-invalid={
                                errors['name'] !== undefined || undefined
                            }
                        />
                        <InputError message={errors['name']} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="category-prefixes">
                            Claves del SAT
                        </Label>
                        <Input
                            id="category-prefixes"
                            name="sat_prefixes"
                            inputMode="numeric"
                            placeholder="Por ejemplo: 9011, 9010"
                            defaultValue={category?.satPrefixes.join(', ')}
                            aria-describedby="category-prefixes-hint"
                            aria-invalid={
                                errors['sat_prefixes'] !== undefined ||
                                undefined
                            }
                        />
                        <p
                            id="category-prefixes-hint"
                            className="text-caption text-muted-foreground"
                        >
                            El inicio de las claves de producto o servicio
                            (c_ClaveProdServ), separadas por comas. Opcional.
                        </p>
                        <InputError message={errors['sat_prefixes']} />
                    </div>
                </div>
            )}
        </FormSheet>
    );
}
