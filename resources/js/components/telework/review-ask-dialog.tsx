import { Camera, Video } from 'lucide-react';
import { useState } from 'react';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { store } from '@/routes/tenant/telework/evidence';

/** Asks for photos from the person (they send them from their portal) or schedules a remote check. */
export default function ReviewAskDialog({
    workplaceId,
    kind,
}: {
    workplaceId: string;
    kind: 'photos' | 'remote_check';
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);
    const photos = kind === 'photos';

    return (
        <>
            <Button variant="outline" onClick={() => setOpen(true)}>
                {photos ? <Camera aria-hidden /> : <Video aria-hidden />}
                {photos ? 'Pedir fotos' : 'Pedir comprobación a distancia'}
            </Button>
            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title={
                    photos
                        ? 'Pedir fotos a la persona'
                        : 'Pedir una comprobación a distancia'
                }
                description={
                    photos
                        ? 'La persona lo verá en su portal y podrá enviar las fotos desde ahí.'
                        : 'Queda anotada como pendiente hasta que registres la comprobación.'
                }
                form={store.form({
                    tenant: tenantSlug,
                    workplace: workplaceId,
                })}
                submit="Pedir"
            >
                {(errors) => (
                    <div className="grid gap-2">
                        <input type="hidden" name="kind" value={kind} />
                        <Label htmlFor={`ask-${kind}-note`}>
                            {photos
                                ? 'Qué debe fotografiar'
                                : 'Qué se va a comprobar'}
                        </Label>
                        <Textarea id={`ask-${kind}-note`} name="note" />
                        <InputError
                            message={errors['note'] ?? errors['workplace']}
                        />
                    </div>
                )}
            </FormDialog>
        </>
    );
}
