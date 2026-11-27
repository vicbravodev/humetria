import { Link } from '@inertiajs/react';
import { Tags } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { show } from '@/routes/tenant/expenses/settings';

/** No categories yet: they come with the first save of the settings, or RH adds its own. */
export default function CategoriesEmpty() {
    const tenantSlug = useTenantSlug();

    return (
        <EmptyState
            icon={Tags}
            title="Aún no hay categorías"
            action={
                <Button variant="outline" asChild>
                    <Link href={show(tenantSlug)}>Ir a los ajustes</Link>
                </Button>
            }
        >
            Al guardar los ajustes por primera vez llegan Hospedaje, Alimentos,
            Transporte, Casetas y gasolina, y Otros. También puedes agregar las
            tuyas.
        </EmptyState>
    );
}
