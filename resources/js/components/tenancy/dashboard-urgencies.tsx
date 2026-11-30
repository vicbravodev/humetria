import { Link } from '@inertiajs/react';
import UrgencyList from '@/components/humetria/urgency-list';
import { Button } from '@/components/ui/button';
import type { NavItem, Urgency } from '@/types';

/**
 * "Atiende primero": what cannot wait, before where each route goes; nothing when nothing is urgent. A route calls it
 * "Antes de seguir" (board V3-Movil). On the Panel, «Ver todos» opens Pendientes (`more`), for whoever has an inbox.
 */
export default function DashboardUrgencies({
    items,
    title = 'Atiende primero',
    more,
}: {
    items: Urgency[];
    title?: string;
    more?: NavItem['href'] | undefined;
}) {
    if (items.length === 0) {
        return null;
    }

    return (
        <section aria-labelledby="urgent" className="flex flex-col gap-3">
            <div className="flex items-center justify-between gap-4">
                <h2 id="urgent" className="text-h3">
                    {title}
                </h2>
                {more !== undefined && (
                    <Button asChild variant="outline">
                        <Link href={more}>Ver todos</Link>
                    </Button>
                )}
            </div>
            <UrgencyList
                items={items.map((item) => ({
                    key: item.href,
                    tag: item.norm,
                    title: item.title,
                    detail: item.detail,
                    action: item.action,
                    href: item.href,
                }))}
            />
        </section>
    );
}
