import { Form, Head } from '@inertiajs/react';
import { MailCheck } from 'lucide-react';
import AuthHeading from '@/components/auth-heading';
import { Button } from '@/components/ui/button';

/**
 * The link sent to the address a company wants its people's replies at: who asked, and a button that confirms (opening the
 * link alone confirms nothing). No account needed.
 */
export default function ReplyToConfirm({
    company,
    address,
    confirmed,
    confirmUrl,
}: {
    company: string;
    address: string;
    confirmed: boolean;
    confirmUrl: string;
}) {
    if (confirmed) {
        return (
            <>
                <Head title="Correo de respuesta confirmado" />
                <AuthHeading icon={MailCheck} title="Dirección confirmada">
                    Las respuestas de la gente de {company} a sus correos
                    llegarán a {address}.
                </AuthHeading>
            </>
        );
    }

    return (
        <Form action={confirmUrl} method="post" className="flex flex-col gap-6">
            {({ processing }) => (
                <>
                    <Head title="Confirma el correo de respuesta" />
                    <AuthHeading title="Confirma el correo de respuesta">
                        {company} quiere que las respuestas de su gente a sus
                        correos lleguen a {address}. Si no lo reconoces, cierra
                        esta página: sin confirmar, nada llega aquí.
                    </AuthHeading>
                    <Button
                        loading={processing}
                        type="submit"
                        className="w-full"
                    >
                        Confirmar dirección
                    </Button>
                </>
            )}
        </Form>
    );
}
