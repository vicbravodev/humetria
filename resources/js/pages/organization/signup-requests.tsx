import { Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import { useState } from 'react';
import PageHeader from '@/components/humetria/page-header';
import Pagination from '@/components/humetria/pagination';
import PlanLimitNotice from '@/components/humetria/plan-limit-notice';
import ReviewSignupRequestSheet from '@/components/organization/review-signup-request-sheet';
import SignupHandOver from '@/components/organization/signup-hand-over';
import SignupRequestsList from '@/components/organization/signup-requests-list';
import SignupRequestsToolbar from '@/components/organization/signup-requests-toolbar';
import { Button } from '@/components/ui/button';
import AccessLinkQr from '@/components/worker-access/access-link-qr';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { index as employees } from '@/routes/tenant/employees';
import { index as signupLinks } from '@/routes/tenant/employees/signup-links';
import type {
    ChoiceOption,
    Paginated,
    PlanLimit,
    SignupRequestCounts,
    SignupRequestFilters,
    SignupRequestRow,
} from '@/types';

/**
 * «Solicitudes de alta»: who registered with a signup link or its QR, for RH to check that they work here before they
 * become employees. A tab at a time, searched and, from a link, narrowed to it.
 */
export default function SignupRequests({
    requests,
    counts,
    filters,
    plan_limit: planLimit,
    genders,
}: {
    requests: Paginated<SignupRequestRow>;
    counts: SignupRequestCounts;
    filters: SignupRequestFilters;
    plan_limit: PlanLimit | null;
    genders: ChoiceOption[];
}) {
    const tenantSlug = useTenantSlug();
    const link = usePage().flash.accessLink;
    const [reviewing, setReviewing] = useState<SignupRequestRow | null>(null);

    setLayoutProps({
        breadcrumbs: [
            { title: 'Empleados', href: employees(tenantSlug) },
            { title: 'Solicitudes de alta' },
        ],
    });

    return (
        <>
            <Head title="Solicitudes de alta · Empleados" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    caption="Empleados"
                    title="Solicitudes de alta"
                    description="Personas que se registraron con un enlace o un QR. Revisa que trabajen aquí antes de aprobarlas."
                >
                    <Button variant="outline" asChild>
                        <Link href={signupLinks(tenantSlug)}>Ver enlaces</Link>
                    </Button>
                </PageHeader>
                {link !== undefined && (
                    <SignupHandOver
                        link={link}
                        qr={<AccessLinkQr qr={link.qr} name={link.name} />}
                    />
                )}
                <PlanLimitNotice
                    limit={planLimit}
                    noun={{ singular: 'persona', plural: 'personas' }}
                    what="personas"
                />
                <SignupRequestsToolbar filters={filters} counts={counts} />
                <SignupRequestsList
                    requests={requests}
                    filters={filters}
                    planLimit={planLimit}
                    onReview={setReviewing}
                />
                <Pagination
                    page={requests}
                    label="Páginas de solicitudes de alta"
                />
            </div>
            {reviewing !== null && (
                <ReviewSignupRequestSheet
                    key={reviewing.id}
                    request={reviewing}
                    genders={genders}
                    onOpenChange={(open) => {
                        if (!open) {
                            setReviewing(null);
                        }
                    }}
                />
            )}
        </>
    );
}
