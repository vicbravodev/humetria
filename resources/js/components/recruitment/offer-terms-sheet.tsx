import FormSheet from '@/components/humetria/form-sheet';
import OfferTermsFields from '@/components/recruitment/offer-terms-fields';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { revise, store } from '@/routes/tenant/recruitment/offers';
import type { OfferTermsValues } from '@/types';

/**
 * «Hacer oferta» for an application, or «Hacer una versión nueva» of an offer (it replaces the one before). Saving leaves it
 * ready to send, or waiting for approval when its pay leaves the vacancy's range.
 */
export default function OfferTermsSheet({
    target,
    terms,
    today,
    open,
    onOpenChange,
}: {
    target: { application: string } | { offer: string };
    terms: OfferTermsValues;
    today: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenant = useTenantSlug();
    const isNew = 'application' in target;

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            title={isNew ? 'Hacer oferta' : 'Hacer una versión nueva'}
            description={
                isNew
                    ? 'Si el salario sale del rango de la vacante, la aprueba alguien con el permiso «Aprobar ofertas» antes de enviarla.'
                    : 'Reemplaza a la versión anterior: el enlace de la persona ya no deja aceptar la vieja.'
            }
            form={
                'application' in target
                    ? store.form({ tenant, application: target.application })
                    : revise.form({ tenant, offer: target.offer })
            }
            submit={isNew ? 'Guardar oferta' : 'Guardar versión nueva'}
        >
            {(errors) => (
                <OfferTermsFields terms={terms} today={today} errors={errors} />
            )}
        </FormSheet>
    );
}
