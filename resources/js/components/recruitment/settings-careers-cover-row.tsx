import { router } from '@inertiajs/react';
import { Image } from 'lucide-react';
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
} from '@/routes/tenant/recruitment/settings/careers/cover';

/** The cover of the careers page, next to the proposal: the team at work is better than a stock photo. */
export default function SettingsCareersCoverRow({
    coverUrl,
    canManage,
}: {
    coverUrl: string | null;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const [uploading, setUploading] = useState(false);
    const [removing, setRemoving] = useState(false);

    return (
        <SettingRow
            icon={Image}
            title="Foto de portada"
            status={
                <Badge variant={coverUrl === null ? 'outline' : 'secondary'}>
                    {coverUrl === null ? 'Sin foto' : 'Con foto'}
                </Badge>
            }
            description="Va junto a la propuesta. Mejor tu equipo trabajando que una foto de catálogo."
            action={
                canManage && (
                    <div className="flex gap-2">
                        {coverUrl !== null && (
                            <Button
                                variant="ghost"
                                onClick={() => setRemoving(true)}
                            >
                                Quitar
                            </Button>
                        )}
                        <Button
                            variant="outline"
                            onClick={() => setUploading(true)}
                        >
                            {coverUrl === null ? 'Subir foto' : 'Cambiar'}
                        </Button>
                    </div>
                )
            }
        >
            {coverUrl !== null && (
                <img
                    src={coverUrl}
                    alt="Foto de portada de la página de empleos"
                    className="aspect-[16/7] w-full max-w-[620px] rounded-lg border object-cover"
                />
            )}
            <SettingsCareersImageSheet
                open={uploading}
                onOpenChange={setUploading}
                title="Foto de portada"
                form={store.form(tenantSlug)}
                field="cover"
            />
            <ConfirmDialog
                open={removing}
                onOpenChange={setRemoving}
                title="¿Quitar la foto de portada?"
                description="La página se ve sin foto hasta que subas otra."
                confirmLabel="Quitar"
                onConfirm={() =>
                    router.delete(destroy.url(tenantSlug), {
                        preserveScroll: true,
                        onFinish: () => setRemoving(false),
                    })
                }
            />
        </SettingRow>
    );
}
