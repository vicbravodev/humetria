import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { nothing } from '@/routes/portal/expenses/requests';

/** An advance given with nothing added yet (lienzo PortalNoGaste): it says so, and the person may say nothing was spent. */
export default function PortalNothingSpent({
    slug,
    requestId,
}: {
    slug: string;
    requestId: string;
}) {
    return (
        <>
            <div>
                <Badge variant="success">Entregado</Badge>
            </div>
            <div className="card p-4 text-muted-foreground">
                Aún no agrega gastos.
            </div>
            <ConfirmDialog
                trigger={
                    <Button variant="outline" className="h-12 w-full">
                        No gasté nada
                    </Button>
                }
                title="¿No gastó nada de su anticipo?"
                description="Tendrá que devolverlo completo y ya no podrá agregar gastos. Contabilidad confirmará cuando lo devuelva."
                confirmLabel="Sí, no gasté nada"
                dismissLabel="Volver"
                destructive={false}
                form={nothing.form({ tenant: slug, request: requestId })}
                preserveScroll
            />
        </>
    );
}
