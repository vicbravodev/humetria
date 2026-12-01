import { Head } from '@inertiajs/react';
import AuthHeading from '@/components/auth-heading';
import AuthStatus from '@/components/auth-status';
import LoginForm from '@/components/login-form';
import SsoEntry from '@/components/sso/sso-entry';
import { home } from '@/routes';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

export default function Login({ status, canResetPassword }: Props) {
    return (
        <>
            <Head title="Iniciar sesión" />

            <AuthHeading title="Inicia sesión">
                Entra a tu cuenta de Humetría.
            </AuthHeading>

            {status && <AuthStatus>{status}</AuthStatus>}

            <LoginForm
                canResetPassword={canResetPassword}
                more={(email) => <SsoEntry email={email} />}
            />

            <p className="text-sm text-muted-foreground">
                ¿Tu empresa aún no usa Humetría?{' '}
                <a
                    href={`${home.url()}#agenda-una-demo`}
                    className="font-medium text-primary underline-offset-4 hover:underline"
                >
                    Agenda una demo
                </a>
            </p>
        </>
    );
}
