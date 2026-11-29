import { router } from '@inertiajs/react';
import { Images, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import SettingRow from '@/components/humetria/setting-row';
import SettingsCareersImageSheet from '@/components/recruitment/settings-careers-image-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    destroy,
    store,
} from '@/routes/tenant/recruitment/settings/careers/photos';
import type { CareersPhoto } from '@/types';

const MAX = 6;

/** Up to six photos of the team and the places, each with its caption, in the order they were added. */
export default function SettingsCareersPhotosRow({
    photos,
    canManage,
}: {
    photos: CareersPhoto[];
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const [adding, setAdding] = useState(false);
    const [removing, setRemoving] = useState<CareersPhoto | null>(null);

    return (
        <SettingRow
            icon={Images}
            title="Fotos del equipo"
            status={
                <Badge variant={photos.length > 0 ? 'secondary' : 'outline'}>
                    {photos.length} de {MAX}
                </Badge>
            }
            description="Tu gente y tus lugares: la planta, el comedor, un turno trabajando. Pide permiso a quien salga en la foto."
            action={
                canManage && (
                    <Button
                        variant="outline"
                        disabled={photos.length >= MAX}
                        onClick={() => setAdding(true)}
                    >
                        <Plus />
                        Agregar foto
                    </Button>
                )
            }
        >
            {photos.length > 0 && (
                <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    {photos.map((photo) => (
                        <li key={photo.id} className="grid gap-1.5">
                            <img
                                src={photo.url}
                                alt={photo.caption}
                                className="aspect-[4/3] w-full rounded-lg border object-cover"
                            />
                            <div className="flex items-start justify-between gap-2">
                                <span className="text-sm text-muted-foreground">
                                    {photo.caption}
                                </span>
                                {canManage && (
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Quitar ${photo.caption}`}
                                        onClick={() => setRemoving(photo)}
                                    >
                                        <Trash2 />
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <SettingsCareersImageSheet
                open={adding}
                onOpenChange={setAdding}
                title="Agregar foto"
                form={store.form(tenantSlug)}
                field="photo"
            />
            <ConfirmDialog
                open={removing !== null}
                onOpenChange={(open) => !open && setRemoving(null)}
                title="¿Quitar esta foto?"
                description="Se borra de la página de empleos y deja de ocupar espacio de tu plan."
                confirmLabel="Quitar"
                onConfirm={() =>
                    removing !== null &&
                    router.delete(
                        destroy.url({ tenant: tenantSlug, photo: removing.id }),
                        {
                            preserveScroll: true,
                            onFinish: () => setRemoving(null),
                        },
                    )
                }
            />
        </SettingRow>
    );
}
