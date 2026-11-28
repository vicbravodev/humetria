import Combobox from '@/components/humetria/combobox';
import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import SettingsCareersLocationPhoto from '@/components/recruitment/settings-careers-location-photo';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { serverSource } from '@/lib/server-options';
import { store } from '@/routes/tenant/recruitment/settings/careers/locations';
import { centers } from '@/routes/tenant/recruitment/options';
import type { CareersLocationRow } from '@/types';

/** A center as candidates read it: where it is, how to get there and a photo. Editing keeps its center. */
export default function SettingsCareersLocationSheet({
    open,
    onOpenChange,
    location,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The center being edited; null for a new one. */
    location: CareersLocationRow | null;
}) {
    const tenantSlug = useTenantSlug();
    const hasPhoto = location !== null && location.photoUrl !== null;

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            title={location === null ? 'Agregar centro' : location.center.label}
            description="Lo ven los candidatos en la página de empleos y en cada vacante de ese centro."
            form={store.form(tenantSlug)}
            submit="Guardar"
        >
            {(errors) => (
                <div className="grid gap-5">
                    {location === null ? (
                        <div className="grid gap-2">
                            <Label htmlFor="careers-center">
                                Centro de trabajo
                            </Label>
                            <Combobox
                                id="careers-center"
                                name="work_center_id"
                                source={serverSource(centers.url(tenantSlug))}
                                placeholder="Elige un centro"
                                invalid={errors['work_center_id'] !== undefined}
                            />
                            <InputError message={errors['work_center_id']} />
                        </div>
                    ) : (
                        <input
                            type="hidden"
                            name="work_center_id"
                            value={location.center.value}
                        />
                    )}
                    <div className="grid gap-2">
                        <Label htmlFor="careers-address">
                            Dirección pública
                        </Label>
                        <Input
                            id="careers-address"
                            name="public_address"
                            maxLength={300}
                            defaultValue={location?.publicAddress}
                            placeholder="Av. Industria 100, Apodaca, N.L."
                            aria-invalid={
                                errors['public_address'] !== undefined ||
                                undefined
                            }
                        />
                        <InputError message={errors['public_address']} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="careers-how">
                            Cómo llegar
                            <span className="font-normal text-muted-foreground">
                                {' '}
                                (opcional)
                            </span>
                        </Label>
                        <Textarea
                            id="careers-how"
                            name="how_to_get_there"
                            rows={4}
                            maxLength={600}
                            defaultValue={location?.howToGetThere ?? ''}
                            placeholder="La ruta 220 deja en la puerta 2. Hay estacionamiento para visitas."
                        />
                        <InputError message={errors['how_to_get_there']} />
                    </div>
                    <SettingsCareersLocationPhoto
                        hasPhoto={hasPhoto}
                        error={errors['photo']}
                    />
                </div>
            )}
        </FormSheet>
    );
}
