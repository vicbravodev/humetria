import { Link } from '@inertiajs/react';
import { WalletCards } from 'lucide-react';
import type { ReactNode } from 'react';
import EmptyState from '@/components/humetria/empty-state';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/billing/accounts';

/** The list without accounts, or with none that matches the search and the kind. */
export default function AccountsEmpty({
    filtered,
    create,
}: {
    filtered: boolean;
    /** «Crear cuenta», for whoever may. */
    create: ReactNode;
}) {
    return filtered ? (
        <EmptyState
            icon={WalletCards}
            title="Ninguna cuenta coincide"
            action={
                <Button asChild variant="outline">
                    <Link href={index()}>Quitar filtros</Link>
                </Button>
            }
        >
            Prueba con otro nombre, RFC o contacto, o con otro tipo de cuenta.
        </EmptyState>
    ) : (
        <EmptyState
            icon={WalletCards}
            title="Aún no hay cuentas"
            action={create}
        >
            Crea la cuenta de quien paga (una empresa o un consultor) y
            vincúlale sus empresas.
        </EmptyState>
    );
}
