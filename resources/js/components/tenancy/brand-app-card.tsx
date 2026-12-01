import { Form } from '@inertiajs/react';
import { Smartphone, Type } from 'lucide-react';
import InputError from '@/components/humetria/input-error';
import Notice from '@/components/humetria/notice';
import SettingRow from '@/components/humetria/setting-row';
import BrandAppIconSlot from '@/components/tenancy/brand-app-icon-slot';
import BrandShortNameField from '@/components/tenancy/brand-short-name-field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/brand/app';
import type { BrandPage } from '@/types';

/** The «Ícono de la app» card of «Marca»: what the company's people see on their home screen and beside their notices. */
export default function BrandAppCard({
    page,
}: {
    page: Pick<
        BrandPage,
        'appIcon' | 'iconBackground' | 'shortName' | 'shortNameDefault'
    >;
}) {
    const slug = useTenantSlug();

    return (
        <Form
            {...update.form(slug)}
            options={{ preserveScroll: true }}
            resetOnSuccess={['app_icon']}
            aria-label="App de tu gente"
            className="flex flex-col gap-6 card p-6 [&>section:first-child]:border-t-0 [&>section:first-child]:pt-0"
        >
            {({ processing, errors, recentlySuccessful }) => (
                <>
                    <SettingRow
                        icon={Smartphone}
                        title="Ícono de la app"
                        status={
                            <Badge variant="secondary">
                                {page.appIcon === null
                                    ? 'Ícono de Humetría'
                                    : 'Subido'}
                            </Badge>
                        }
                        description="Lo que ve tu gente en la pantalla de inicio de su teléfono y junto a sus avisos. Sin ícono, la app usa el de Humetría."
                    >
                        <div className="flex flex-col gap-4">
                            <BrandAppIconSlot
                                icon={page.appIcon}
                                error={errors['app_icon']}
                            />
                            <div className="grid gap-2">
                                <label
                                    htmlFor="icon-background"
                                    className="text-sm font-medium"
                                >
                                    Fondo del ícono
                                </label>
                                <div className="flex items-center gap-3">
                                    <input
                                        id="icon-background"
                                        type="color"
                                        name="icon_background"
                                        defaultValue={page.iconBackground}
                                        className="h-11 w-14 cursor-pointer rounded-md border bg-card p-1"
                                    />
                                    <p className="text-sm text-muted-foreground">
                                        Se ve detrás de tu marca: los teléfonos
                                        no muestran transparencia.
                                    </p>
                                </div>
                                <InputError
                                    message={errors['icon_background']}
                                />
                            </div>
                        </div>
                    </SettingRow>
                    <SettingRow
                        icon={Type}
                        title="Nombre corto de la app"
                        description="El nombre bajo el ícono, en la pantalla de inicio. Caben 12 caracteres."
                    >
                        <BrandShortNameField
                            current={page.shortName}
                            fallback={page.shortNameDefault}
                            error={errors['short_name']}
                        />
                    </SettingRow>
                    <Notice tone="info">
                        En los teléfonos que ya instalaron la app, el ícono y el
                        nombre anteriores se conservan (en iPhone, hasta volver
                        a instalarla).
                    </Notice>
                    <div className="flex justify-end border-t pt-4">
                        <Button loading={processing} done={recentlySuccessful}>
                            Guardar
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
