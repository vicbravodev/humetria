import { router } from '@inertiajs/react';
import { Archive, ChartColumn, Copy, Pencil } from 'lucide-react';
import RowMenu from '@/components/humetria/row-menu';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { useScenarioRoutes } from '@/hooks/use-scenario-routes';
import { archive, duplicate } from '@/routes/tenant/compensation/scenarios';
import type { ScenarioRow } from '@/types';

/** Edit a scenario, make a copy to try a variation, or archive it (never delete: a scenario is kept). */
export default function ScenarioRowActions({
    scenario,
}: {
    scenario: ScenarioRow;
}) {
    const tenantSlug = useTenantSlug();
    const { edit, report } = useScenarioRoutes();
    const ids = { tenant: tenantSlug, scenario: scenario.id };
    const send = (action: typeof archive) =>
        router.post(action.url(ids), {}, { preserveScroll: true });

    return (
        <RowMenu
            label={`Acciones de ${scenario.name}`}
            test="scenario-actions"
            items={[
                {
                    label: 'Ver reporte',
                    icon: ChartColumn,
                    href: report.url(ids),
                },
                { label: 'Editar', icon: Pencil, href: edit.url(ids) },
                {
                    label: 'Duplicar',
                    icon: Copy,
                    afterClose: () => send(duplicate),
                },
                ...(scenario.archived
                    ? []
                    : [
                          {
                              label: 'Archivar',
                              icon: Archive,
                              afterClose: () => send(archive),
                              destructive: true,
                          },
                      ]),
            ]}
        />
    );
}
