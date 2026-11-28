import { Link } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { index as policies } from '@/routes/tenant/vacations/policies';

const STEPS = [
    {
        title: 'Revisa tu política',
        body: 'Por defecto sigue la ley. Si das más días, crea tu política.',
    },
    {
        title: 'Carga los saldos iniciales',
        body: 'Los días que cada persona ya tiene, por archivo.',
    },
    {
        title: 'Comparte el portal',
        body: 'Cada persona pide sus vacaciones y su jefe las responde.',
    },
];

/** What an empty company does first: three numbered steps and a single button. */
export default function FirstSteps() {
    const tenantSlug = useTenantSlug();

    return (
        <EmptyState
            icon={CalendarDays}
            title="Vacaciones empieza aquí"
            steps={STEPS}
            action={
                <Button asChild className="max-sm:h-11 max-sm:w-full">
                    <Link href={policies.url(tenantSlug)}>
                        Empezar por la política
                    </Link>
                </Button>
            }
        >
            Tres pasos y tu gente pide sus días desde el celular.
        </EmptyState>
    );
}
