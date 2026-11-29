import { Form } from '@inertiajs/react';
import { Send } from 'lucide-react';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';

/** «Pedir el acuse en su portal» (artboard contrato): emails the person to read their contract and sign its acknowledgement. */
export default function ContractRequestButton({ url }: { url: string }) {
    return (
        <Form action={url} method="post" options={{ preserveScroll: true }}>
            {({ processing, errors }) => (
                <>
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={processing}
                    >
                        <Send aria-hidden="true" />
                        Pedir el acuse en su portal
                    </Button>
                    <InputError message={errors['acknowledgement']} />
                </>
            )}
        </Form>
    );
}
