import { Building2 } from 'lucide-react';
import { Button } from '@/components/ui/button';

/** On a company's own sign-in, the way in with its identity provider: straight to it, no email to find it by. */
export default function SsoCompanyEntry({ href }: { href: string }) {
    return (
        <Button asChild variant="outline" className="w-full">
            <a href={href}>
                <Building2 aria-hidden />
                Continuar con SSO
            </a>
        </Button>
    );
}
