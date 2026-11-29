import { router } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    Pencil,
    SlidersHorizontal,
} from 'lucide-react';
import { useState } from 'react';
import EditBenefitSheet from '@/components/compensation/edit-benefit-sheet';
import TermsSheet from '@/components/compensation/terms-sheet';
import RowMenu from '@/components/humetria/row-menu';
import type { RowMenuItem } from '@/components/humetria/row-menu';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { archive, restore } from '@/routes/tenant/compensation/benefits';
import type { BenefitChoices, BenefitRow } from '@/types';

type Action = 'terms' | 'edit';

/** Terms for all; edit and archive only for one the company made up; an archived one is only restored. */
function benefitItems(
    benefit: BenefitRow,
    {
        open,
        send,
    }: {
        open: (action: Action) => void;
        send: (action: typeof archive) => void;
    },
): RowMenuItem[] {
    if (benefit.archived) {
        return [
            {
                label: 'Restaurar',
                icon: ArchiveRestore,
                afterClose: () => send(restore),
            },
        ];
    }

    const terms = {
        label: 'Términos',
        icon: SlidersHorizontal,
        onSelect: () => open('terms'),
    };

    return benefit.is_base
        ? [terms]
        : [
              terms,
              { label: 'Editar', icon: Pencil, onSelect: () => open('edit') },
              {
                  label: 'Archivar',
                  icon: Archive,
                  afterClose: () => send(archive),
                  destructive: true,
              },
          ];
}

/**
 * Every benefit has its terms edited. One the company made up can also be edited and archived (never deleted: its
 * terms are kept); a base one cannot, and an archived one is restored.
 */
export default function BenefitRowActions({
    benefit,
    choices,
}: {
    benefit: BenefitRow;
    choices: BenefitChoices;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState<Action | null>(null);
    const sheet = (action: Action) => ({
        open: open === action,
        onOpenChange: (isOpen: boolean) => setOpen(isOpen ? action : null),
    });
    const ids = { tenant: tenantSlug, benefit: benefit.id };

    return (
        <>
            <RowMenu
                label={`Acciones de ${benefit.name}`}
                test="benefit-actions"
                items={benefitItems(benefit, {
                    open: setOpen,
                    send: (action) =>
                        router.post(
                            action.url(ids),
                            {},
                            { preserveScroll: true },
                        ),
                })}
            />
            <TermsSheet benefit={benefit} {...sheet('terms')} />
            {!benefit.is_base && (
                <EditBenefitSheet
                    benefit={benefit}
                    choices={choices}
                    {...sheet('edit')}
                />
            )}
        </>
    );
}
