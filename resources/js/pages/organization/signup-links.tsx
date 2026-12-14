import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { Link2 } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import Notice from '@/components/humetria/notice';
import PageHeader from '@/components/humetria/page-header';
import Pagination from '@/components/humetria/pagination';
import CreateSignupLinkSheet from '@/components/organization/create-signup-link-sheet';
import SignupLinksTable from '@/components/organization/signup-links-table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { pendingSentence } from '@/lib/organization/signup-links';
import type { SignupPending } from '@/lib/organization/signup-links';
import { index as employees } from '@/routes/tenant/employees';
import { index as signupRequests } from '@/routes/tenant/employees/signup-requests';
import type { Paginated, SignupLinkRow } from '@/types';

/**
 * «Enlaces de alta»: a link or a poster with a QR per work center, through which its people register themselves; nobody
 * becomes an employee until RH approves them.
 */
export default function SignupLinks({
    links,
    pending,
    days,
    invites_by_whatsapp: invitesByWhatsApp,
}: {
    links: Paginated<SignupLinkRow>;
    pending: SignupPending;
    days: number;
    invites_by_whatsapp: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const waiting = pendingSentence(pending);

    setLayoutProps({
        breadcrumbs: [
            { title: 'Empleados', href: employees(tenantSlug) },
            { title: 'Enlaces de alta' },
        ],
    });

    const create = (
        <CreateSignupLinkSheet
            days={days}
            invitesByWhatsApp={invitesByWhatsApp}
        />
    );

    return (
        <>
            <Head title="Enlaces de alta · Empleados" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    caption="Empleados"
                    title="Enlaces de alta"
                    description="Comparte un enlace o un cartel con QR para que tu personal se registre solo. Nadie entra hasta que tú lo apruebas."
                >
                    {links.data.length > 0 && create}
                </PageHeader>
                {pending.total > 0 && (
                    <Notice
                        tone="info"
                        data-test="signup-pending"
                        action={
                            <Link
                                href={signupRequests(tenantSlug)}
                                className="touch-hit text-sm font-semibold underline underline-offset-4"
                            >
                                Revisar solicitudes
                            </Link>
                        }
                    >
                        <span>
                            <strong>{waiting.lead}</strong> {waiting.rest}
                        </span>
                    </Notice>
                )}
                {links.data.length === 0 ? (
                    <EmptyState
                        icon={Link2}
                        title="Aún no hay enlaces de alta"
                        action={create}
                    >
                        Crea uno por centro de trabajo y compártelo como enlace
                        o como cartel con QR. Cada persona llena sus datos y tú
                        apruebas quién entra.
                    </EmptyState>
                ) : (
                    <SignupLinksTable links={links.data} days={days} />
                )}
                <Pagination page={links} label="Páginas de enlaces de alta" />
                <p className="text-meta text-muted-foreground">
                    Un enlace por centro de trabajo. Cada enlace vence a los{' '}
                    {days} días y puedes renovarlo. Los sindicatos no tienen
                    enlaces.
                </p>
            </div>
        </>
    );
}
