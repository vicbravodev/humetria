import { Head, Link, usePage } from '@inertiajs/react';
import AuthHeading from '@/components/auth-heading';
import AuthStatus from '@/components/auth-status';
import LoginForm from '@/components/login-form';
import SsoCompanyEntry from '@/components/sso/sso-company-entry';
import { login } from '@/routes';

type Props = {
    status?: string;
    canResetPassword: boolean;
    /** Where its single sign-on starts; null while the company cannot use it. */
    sso: string | null;
};

/** The sign-in of one company (M4): the general one's form, in its name; whoever signs in lands in it. */
export default function CompanyLogin({ status, canResetPassword, sso }: Props) {
    const company = usePage().props.brand?.name ?? '';

    return (
        <>
            <Head title={`Entra a ${company}`} />

            <AuthHeading title={`Entra a ${company}`}>
                Con tu cuenta del panel de Recursos Humanos.
            </AuthHeading>

            {status && <AuthStatus>{status}</AuthStatus>}

            <LoginForm
                canResetPassword={canResetPassword}
                more={
                    sso === null
                        ? undefined
                        : () => <SsoCompanyEntry href={sso} />
                }
            />

            <p className="text-sm text-muted-foreground">
                ¿No trabajas en {company}?{' '}
                <Link
                    href={login()}
                    className="font-medium text-primary underline-offset-4 hover:underline"
                >
                    Entra por el acceso general
                </Link>
            </p>
        </>
    );
}
