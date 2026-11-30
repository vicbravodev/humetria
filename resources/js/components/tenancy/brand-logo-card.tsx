import { Form } from '@inertiajs/react';
import { Image } from 'lucide-react';
import SettingRow from '@/components/humetria/setting-row';
import TenantLogoSlot from '@/components/tenancy/tenant-logo-slot';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/brand/logos';
import { destroy } from '@/routes/tenant/brand/logo';
import { destroy as destroyDark } from '@/routes/tenant/brand/logo-dark';

const STATUS = (logo: string | null, darkLogo: string | null): string =>
    logo === null
        ? 'Sin logo'
        : darkLogo === null
          ? 'Solo claro'
          : 'Claro y oscuro';

/** The «Logo» card of «Marca»: the logo for light, the one for dark, with their own «Guardar». */
export default function BrandLogoCard({
    logo,
    darkLogo,
}: {
    logo: string | null;
    darkLogo: string | null;
}) {
    const slug = useTenantSlug();

    return (
        <Form
            {...update.form(slug)}
            options={{ preserveScroll: true }}
            resetOnSuccess
            aria-label="Logo"
            className="flex flex-col gap-6 card p-6 [&>section:first-child]:border-t-0 [&>section:first-child]:pt-0"
        >
            {({ processing, errors, recentlySuccessful }) => (
                <>
                    <SettingRow
                        icon={Image}
                        title="Logo"
                        status={
                            <Badge variant="secondary">
                                {STATUS(logo, darkLogo)}
                            </Badge>
                        }
                        description={
                            logo === null
                                ? 'Reemplaza a Humetría arriba del panel, del portal, de las encuestas, de los reportes y de los correos. Mientras no tengas, se ven tus iniciales y tu nombre.'
                                : 'Reemplaza a Humetría arriba del panel, del portal, de las encuestas, de los reportes y de los correos.'
                        }
                    >
                        <div className="flex flex-col gap-5">
                            <TenantLogoSlot
                                id="brand-logo"
                                name="logo"
                                label="Logo para modo claro"
                                hint="PNG, JPG o WebP de hasta 2 MB y al menos 40 px de alto. Se recortan los márgenes vacíos; mejor con fondo transparente."
                                current={logo}
                                remove={destroy.form(slug)}
                                error={errors['logo']}
                            />
                            <TenantLogoSlot
                                id="brand-logo-dark"
                                name="logo_dark"
                                label="Logo para modo oscuro"
                                optional
                                hint="Con las letras claras, para que se lea sobre fondo oscuro. Sin él se usa el de modo claro."
                                current={darkLogo}
                                remove={destroyDark.form(slug)}
                                onDark
                                error={errors['logo_dark']}
                            />
                        </div>
                    </SettingRow>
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
