import { Form } from '@inertiajs/react';
import { Palette } from 'lucide-react';
import SettingRow from '@/components/humetria/setting-row';
import BrandAccentReadings from '@/components/tenancy/brand-accent-readings';
import TenantBrandColorField from '@/components/tenancy/tenant-brand-color-field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/brand/color';
import type { BrandPage } from '@/types';

/** The «Color de acento» card of «Marca»: an accent of its own and, honestly, what the pages will show of it. */
export default function BrandColorCard({
    color,
    accent,
}: Pick<BrandPage, 'color' | 'accent'>) {
    const slug = useTenantSlug();

    return (
        <Form
            {...update.form(slug)}
            options={{ preserveScroll: true }}
            aria-label="Color de acento"
            className="flex flex-col gap-6 card p-6 [&>section:first-child]:border-t-0 [&>section:first-child]:pt-0"
        >
            {({ processing, errors, recentlySuccessful }) => (
                <>
                    <SettingRow
                        icon={Palette}
                        title="Color de acento"
                        status={
                            <Badge variant="secondary">
                                {color === null
                                    ? 'Verde de Humetría'
                                    : 'Color propio'}
                            </Badge>
                        }
                        description="El color de los botones, los enlaces y lo que eliges. Lo ajustamos solo lo necesario para que el texto se lea bien en claro y en oscuro."
                    >
                        <div className="flex flex-col gap-4">
                            <TenantBrandColorField
                                current={color}
                                error={errors['brand_color']}
                            />
                            {color !== null && accent !== null && (
                                <BrandAccentReadings
                                    picked={color}
                                    light={accent.light}
                                    dark={accent.dark}
                                />
                            )}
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
