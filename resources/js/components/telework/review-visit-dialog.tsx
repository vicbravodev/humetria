import { House } from 'lucide-react';
import { useState } from 'react';
import DatePicker from '@/components/humetria/date-picker';
import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import ReviewDecisionFields from '@/components/telework/review-decision-fields';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { SheetTrigger } from '@/components/ui/sheet';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { store } from '@/routes/tenant/telework/workplaces/visit';

/** Records, from the side panel, an in-person visit under an authorization the person already gave, with its decision. */
export default function ReviewVisitDialog({
    workplaceId,
    authorizationId,
}: {
    workplaceId: string;
    authorizationId: string;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);

    return (
        <FormSheet
            open={open}
            onOpenChange={setOpen}
            title="Registrar la visita"
            description="La visita cuenta con la autorización escrita de la persona."
            form={store.form({ tenant: tenantSlug, workplace: workplaceId })}
            submit="Registrar visita"
            trigger={
                <SheetTrigger asChild>
                    <Button size="sm">
                        <House aria-hidden />
                        Registrar la visita
                    </Button>
                </SheetTrigger>
            }
        >
            {(errors) => (
                <>
                    <input
                        type="hidden"
                        name="visit_authorization_id"
                        value={authorizationId}
                    />
                    <div className="grid gap-2">
                        <Label htmlFor="visit-visited-on">
                            Fecha de la visita
                        </Label>
                        <DatePicker
                            id="visit-visited-on"
                            name="visited_on"
                            invalid={errors['visited_on'] !== undefined}
                        />
                        <InputError message={errors['visited_on']} />
                    </div>
                    <ReviewDecisionFields idPrefix="visit" errors={errors} />
                    {/* What refuses the decision as a whole: the place is retired, or the authorization is not valid. */}
                    <InputError
                        message={
                            errors['application'] ??
                            errors['workplace'] ??
                            errors['visit_authorization_id']
                        }
                    />
                </>
            )}
        </FormSheet>
    );
}
