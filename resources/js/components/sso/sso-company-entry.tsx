import { usePage } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';

/**
 * On a company's own sign-in, the way in with its identity provider: straight to it, no email to find it by. A refusal on
 * the way back lands here, with the same words as on the general sign-in.
 */
export default function SsoCompanyEntry({ href }: { href: string }) {
    const refused = usePage().props.errors['sso'];

    return (
        <div className="grid gap-2">
            <Button asChild variant="outline" className="w-full">
                <a href={href}>
                    <Building2 aria-hidden />
                    Continuar con SSO
                </a>
            </Button>
            <InputError message={refused} />
        </div>
    );
}
