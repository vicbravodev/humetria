import { Link } from '@inertiajs/react';
import Notice from '@/components/humetria/notice';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { countOf } from '@/lib/plural';
import { index as requests } from '@/routes/tenant/expenses/requests';

/** The advances past their date without proof, today: how many, and where to resolve them. */
export default function DashboardOverdueNotice({ count }: { count: number }) {
    const tenantSlug = useTenantSlug();

    return (
        <Notice>
            <strong>{countOf(count, 'anticipo', 'anticipos')}</strong>{' '}
            {count === 1 ? 'pasó su fecha' : 'pasaron su fecha'} sin comprobar.{' '}
            {count === 1 ? 'Resuélvelo' : 'Resuélvelos'} desde{' '}
            <Link
                href={requests.url(tenantSlug, { query: { tab: 'overdue' } })}
                className="touch-hit font-medium underline underline-offset-4"
            >
                Solicitudes › Vencidos
            </Link>
            .
        </Notice>
    );
}
