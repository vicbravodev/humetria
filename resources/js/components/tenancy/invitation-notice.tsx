import { Form, Link } from '@inertiajs/react';
import { Link2Off } from 'lucide-react';
import AuthHeading from '@/components/auth-heading';
import { Button } from '@/components/ui/button';
import { login as companyLogin } from '@/routes/company';
import { accept, switchAccount } from '@/routes/invitations';
import type { InvitationPage } from '@/types/invitation-page';

type Props = Exclude<InvitationPage, { state: 'new_account' }>;

/** What the invitation page says when it asks for no new account: the link is dead, or an existing account goes on. */
export default function InvitationNotice(props: Props) {
    switch (props.state) {
        case 'invalid':
            return (
                <AuthHeading
                    icon={Link2Off}
                    title="Este enlace ya no es válido"
                >
                    Venció, ya se usó o quien lo envió lo canceló. Pide uno
                    nuevo a quien te invitó.
                </AuthHeading>
            );
        case 'sign_in':
            return (
                <>
                    <AuthHeading title="Ya tienes una cuenta">
                        Inicia sesión para unirte a {props.trade_name}.
                    </AuthHeading>
                    <Button asChild className="w-full">
                        <Link href={companyLogin(props.slug)}>
                            Iniciar sesión
                        </Link>
                    </Button>
                </>
            );
        case 'confirm':
            return (
                <Form
                    {...accept.form(props.token)}
                    className="flex flex-col gap-6"
                >
                    {({ processing }) => (
                        <>
                            <AuthHeading title={`Únete a ${props.trade_name}`}>
                                Entrarás a {props.trade_name} con la cuenta que
                                ya tienes.
                            </AuthHeading>
                            <Button
                                loading={processing}
                                type="submit"
                                className="w-full"
                            >
                                Aceptar invitación
                            </Button>
                        </>
                    )}
                </Form>
            );
        case 'other_account':
            return (
                <Form
                    {...switchAccount.form(props.token)}
                    className="flex flex-col gap-6"
                >
                    {({ processing }) => (
                        <>
                            <AuthHeading title="Entraste con otra cuenta">
                                Esta invitación es para {props.email}. Cierra
                                sesión para continuar.
                            </AuthHeading>
                            <Button
                                loading={processing}
                                type="submit"
                                className="w-full"
                            >
                                Cerrar sesión y continuar
                            </Button>
                        </>
                    )}
                </Form>
            );
    }
}
