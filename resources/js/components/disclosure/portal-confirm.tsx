import { Form } from '@inertiajs/react';
import PortalSignLink from '@/components/disclosure/portal-sign-link';
import { Button } from '@/components/ui/button';
import { acknowledge } from '@/routes/portal/policy';

/**
 * The confirmation without a signature of a person with no key (criterio C-53), stuck to the foot of the screen while it is
 * pending, with the way to sign it instead.
 */
export default function PortalConfirm({
    slug,
    documentId,
    signUrl,
}: {
    slug: string;
    documentId: string;
    signUrl: string;
}) {
    return (
        <Form
            {...acknowledge.form({ tenant: slug })}
            transform={() => ({ document: documentId })}
            options={{ preserveScroll: true }}
            className="flex flex-col gap-2.5"
        >
            {({ processing, errors }) => (
                <>
                    {errors['document'] !== undefined && (
                        <p role="alert" className="text-base text-destructive">
                            {errors['document']}
                        </p>
                    )}
                    <Button
                        loading={processing}
                        className="h-14 w-full text-lead"
                    >
                        Confirmar que la leí
                    </Button>
                    <PortalSignLink signUrl={signUrl} primary={false} />
                </>
            )}
        </Form>
    );
}
