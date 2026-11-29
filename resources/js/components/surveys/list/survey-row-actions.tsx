import { router } from '@inertiajs/react';
import { Copy, Pencil, Share2 } from 'lucide-react';
import RowMenu from '@/components/humetria/row-menu';
import type { RowMenuItem } from '@/components/humetria/row-menu';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { builder, duplicate, show } from '@/routes/tenant/surveys';
import type { SurveyRow } from '@/types';

/** What a survey of the list can do besides opening it, only for whoever manages it. */
export default function SurveyRowActions({ survey }: { survey: SurveyRow }) {
    const tenantSlug = useTenantSlug();

    if (!survey.manageable) {
        return null;
    }

    const items: RowMenuItem[] = [
        ...(survey.versionId === null
            ? []
            : [
                  {
                      label: 'Editar preguntas',
                      icon: Pencil,
                      href: builder.url([
                          tenantSlug,
                          survey.id,
                          survey.versionId,
                      ]),
                  },
              ]),
        {
            label: 'Duplicar',
            icon: Copy,
            onSelect: () =>
                router.post(duplicate.url([tenantSlug, survey.id]), {
                    name: `Copia de ${survey.name}`.slice(0, 120),
                    mode: survey.mode,
                }),
        },
        {
            label: 'Compartir',
            icon: Share2,
            href: show.url([tenantSlug, survey.id], {
                query: { share: '1' },
            }),
        },
    ];

    return <RowMenu label={`Acciones de ${survey.name}`} items={items} />;
}
