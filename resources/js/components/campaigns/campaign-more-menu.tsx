import RowMenu from '@/components/humetria/row-menu';
import type { RowMenuItem } from '@/components/humetria/row-menu';
import { results } from '@/routes/tenant/campaigns';
import type { CampaignDialog, CampaignKind } from '@/types';

/** The "⋯" of a running evaluation: what is done now and then, so the header keeps only the usual. */
export default function CampaignMoreMenu({
    route,
    kind,
    canReplace,
    onOpen,
}: {
    /** The company's slug and the campaign's id. */
    route: [string, string];
    kind: CampaignKind;
    canReplace: boolean;
    onOpen: (dialog: CampaignDialog) => void;
}) {
    const items: RowMenuItem[] = [
        { label: 'Ver resultados', href: results(route) },
        ...(kind === 'nom035_evaluation'
            ? [
                  {
                      label: 'Invitar a quien falte',
                      onSelect: () => onOpen('invite'),
                  },
              ]
            : []),
        ...(canReplace
            ? [
                  {
                      label: 'Sortear reemplazos',
                      onSelect: () => onOpen('replacements'),
                  },
              ]
            : []),
        {
            label: 'Cerrar evaluación',
            destructive: true,
            onSelect: () => onOpen('close'),
        },
    ];

    return (
        <RowMenu
            label="Más acciones"
            items={items}
            data-tour="close-evaluation"
            header
        />
    );
}
