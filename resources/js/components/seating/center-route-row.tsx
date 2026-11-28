import { Link } from '@inertiajs/react';
import StageBar from '@/components/humetria/stage-bar';
import { Button } from '@/components/ui/button';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { stageStates } from '@/lib/dashboard';
import { nextInCenter } from '@/lib/seating/centers';
import { certificate, route } from '@/routes/tenant/seating';
import { applies } from '@/routes/tenant/work-centers';
import type { SeatingCenterCard } from '@/types';

/** A center on the Ley Silla list (the pattern of board V2-Centros-N037): its people, where it stands, what comes next and its route. */
export default function CenterRouteRow({ card }: { card: SeatingCenterCard }) {
    const tenantSlug = useTenantSlug();
    const at: [string, string] = [tenantSlug, card.id];
    const [href, action] = card.route.applies
        ? [route(at), 'Abrir ruta']
        : card.route.answered
          ? [certificate(at), 'Ver constancia']
          : [applies(at, { query: { norm: 'seating' } }), 'Contestar'];
    const done = card.route.done.filter(Boolean).length;

    return (
        <TableRow>
            <TableCell className="whitespace-normal max-md:w-full">
                <p className="font-medium">{card.name}</p>
                <p className="text-sm text-muted-foreground">{card.activity}</p>
            </TableCell>
            <TableCell className="tabular-nums">
                <span className="md:sr-only">De pie: </span>
                {card.people}
            </TableCell>
            <TableCell className="max-md:w-full">
                <div className="flex flex-col gap-1.5">
                    {card.route.applies && (
                        <StageBar states={stageStates(card.route)} />
                    )}
                    <span className="text-sm text-muted-foreground">
                        {card.route.applies
                            ? `${done} de 6 etapas`
                            : card.route.answered
                              ? 'No aplica'
                              : 'Falta contestar'}
                    </span>
                </div>
            </TableCell>
            <TableCell className="text-sm whitespace-normal max-md:w-full">
                {nextInCenter(card)}
            </TableCell>
            <TableCell className="text-right">
                <Button asChild variant="outline">
                    <Link href={href}>
                        {action}
                        <span className="sr-only"> de {card.name}</span>
                    </Link>
                </Button>
            </TableCell>
        </TableRow>
    );
}
