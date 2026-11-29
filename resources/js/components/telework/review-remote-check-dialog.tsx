import { Video } from 'lucide-react';
import { useState } from 'react';
import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import ReviewDecisionFields from '@/components/telework/review-decision-fields';
import { Button } from '@/components/ui/button';
import { SheetTrigger } from '@/components/ui/sheet';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { store } from '@/routes/tenant/telework/workplaces/remote-check';

/** Records, from the side panel, a remote check the Comisión did (a call, a video) and its decision; it closes the ones asked for. */
export default function ReviewRemoteCheckDialog({
    workplaceId,
}: {
    workplaceId: string;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);

    return (
        <FormSheet
            open={open}
            onOpenChange={setOpen}
            title="Registrar una comprobación a distancia"
            description="Anota qué se vio y decide sobre el lugar."
            form={store.form({ tenant: tenantSlug, workplace: workplaceId })}
            submit="Registrar comprobación"
            trigger={
                <SheetTrigger asChild>
                    <Button variant="outline">
                        <Video aria-hidden />
                        Registrar comprobación a distancia
                    </Button>
                </SheetTrigger>
            }
        >
            {(errors) => (
                <>
                    <ReviewDecisionFields idPrefix="remote" errors={errors} />
                    {/* What refuses the decision as a whole: the place is retired, or the person has not answered a list to validate on. */}
                    <InputError
                        message={errors['application'] ?? errors['workplace']}
                    />
                </>
            )}
        </FormSheet>
    );
}
