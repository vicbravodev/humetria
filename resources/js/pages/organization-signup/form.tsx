import { Head } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import type { FormEvent } from 'react';
import SignupGuard from '@/components/organization-signup/signup-guard';
import SignupFields from '@/components/organization-signup/signup-fields';
import SignupNotice from '@/components/organization-signup/signup-notice';
import SignupProblem from '@/components/organization-signup/signup-problem';
import SignupSent from '@/components/organization-signup/signup-sent';
import PersonFrame from '@/components/person-frame';
import { Button } from '@/components/ui/button';
import { useSignupForm } from '@/hooks/use-signup-form';
import { store } from '@/routes/signup';

type Gender = { value: string; label: string };

/**
 * «Regístrese en …»: the form a person opens from the link or the poster of their work center. It asks only what the
 * invitation needs; Recursos Humanos approves each request. Sending goes with the page's signed ticket and a field only a bot
 * fills; if it fails, everything typed stays in the form.
 */
export default function SignupForm({
    company,
    center,
    area,
    token,
    asksKeyword,
    emailRequired,
    genders,
    notice,
    ticket,
}: {
    company: string;
    center: string;
    area: string | null;
    token: string;
    asksKeyword: boolean;
    emailRequired: boolean;
    genders: Gender[];
    notice: string;
    noticeVersion: number;
    ticket: string;
}) {
    const signup = useSignupForm(store.url(token));
    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        signup.send(event.currentTarget);
    };

    if (signup.sent !== undefined) {
        return (
            <SignupSent
                company={company}
                sent={signup.sent}
                whatsApp={!emailRequired}
            />
        );
    }

    return (
        <PersonFrame
            company={company}
            area={{ icon: UserPlus, label: 'Alta de personal' }}
            keepOnResume
            actions={
                <Button
                    type="submit"
                    form="signup-form"
                    disabled={signup.processing}
                    className="h-14 w-full text-lg font-semibold"
                >
                    {signup.processing ? 'Enviando…' : 'Enviar solicitud'}
                </Button>
            }
        >
            <Head title={`Regístrese en ${company}`} />
            <form
                id="signup-form"
                onSubmit={submit}
                noValidate
                className="flex w-full max-w-md flex-col gap-5"
            >
                <div className="flex flex-col gap-1">
                    <h1 className="text-2xl font-semibold text-balance">
                        Regístrese en {company}
                    </h1>
                    <p className="text-muted-foreground">
                        {[center, area]
                            .filter((part) => part !== null)
                            .join(' · ')}
                        . Llene sus datos y Recursos Humanos revisará su
                        solicitud. Le avisaremos cuando su acceso esté listo.
                    </p>
                </div>
                {signup.problem !== undefined && (
                    <SignupProblem
                        problem={signup.problem}
                        processing={signup.processing}
                        onRetry={signup.retry}
                    />
                )}
                <SignupGuard ticket={ticket} error={signup.errors.ticket} />
                <SignupFields
                    asksKeyword={asksKeyword}
                    emailRequired={emailRequired}
                    genders={genders}
                    errors={signup.errors}
                />
                <SignupNotice
                    company={company}
                    notice={notice}
                    error={signup.errors.notice}
                />
                <p className="text-base text-muted-foreground">
                    Si se equivocó, puede enviar la solicitud otra vez.
                </p>
            </form>
        </PersonFrame>
    );
}
