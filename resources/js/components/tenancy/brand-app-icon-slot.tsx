import { ImageUp } from 'lucide-react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import FileDropZone from '@/components/humetria/file-drop-zone';
import InputError from '@/components/humetria/input-error';
import BrandAppIconPair from '@/components/tenancy/brand-app-icon-pair';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { destroy } from '@/routes/tenant/brand/app-icon';
import type { AppIcon } from '@/types';

/** The icon the app has (as iPhone and Android draw it), the way to take it off, and the square mark to change it. */
export default function BrandAppIconSlot({
    icon,
    error,
}: {
    icon: AppIcon | null;
    error: string | undefined;
}) {
    const slug = useTenantSlug();

    return (
        <div className="grid gap-2">
            <div className="flex items-center justify-between gap-4 rounded-lg border bg-card p-4">
                <BrandAppIconPair icon={icon} />
                {icon === null ? (
                    <p className="max-w-60 text-sm text-muted-foreground">
                        Hoy tu gente ve el ícono de Humetría con el nombre de tu
                        empresa.
                    </p>
                ) : (
                    <ConfirmDialog
                        trigger={
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                aria-label="Quitar: Ícono de la app"
                            >
                                Quitar
                            </Button>
                        }
                        title="¿Quitar el ícono de la app?"
                        description="La app vuelve al ícono de Humetría. En los teléfonos que ya la instalaron se conserva el que tenían."
                        confirmLabel="Quitar ícono"
                        form={destroy.form(slug)}
                        preserveScroll
                    />
                )}
            </div>
            <FileDropZone
                id="app-icon"
                name="app_icon"
                accept="image/png,image/jpeg,image/webp"
                icon={ImageUp}
                title={
                    icon === null
                        ? 'Arrastra aquí el archivo o elígelo'
                        : 'Cambiar: arrástralo o elígelo'
                }
                hint="Tu marca en cuadrado, de al menos 512 × 512 px, en PNG, JPG o WebP (SVG no). Deja aire alrededor: Android la recorta en círculo."
                invalid={error !== undefined}
                describedBy="app-icon-error"
            />
            <InputError id="app-icon-error" message={error} />
        </div>
    );
}
