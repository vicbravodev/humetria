import { Head, usePage } from '@inertiajs/react';
import Pagination from '@/components/humetria/pagination';
import PageHeader from '@/components/humetria/page-header';
import CreateTenantDialog from '@/components/tenancy/create-tenant-dialog';
import TenantsEmpty from '@/components/tenancy/tenants-empty';
import TenantsToolbar from '@/components/tenancy/tenants-toolbar';
import TenantsWorkArea from '@/components/tenancy/tenants-work-area';
import { companiesSummary, tenantsFiltered } from '@/lib/tenant-status';
import type {
    Paginated,
    StaffMember,
    TenantFilters,
    TenantPrefill,
    TenantRow,
    TenantView,
} from '@/types';

export default function Tenants({
    tenants,
    activationMinDate,
    filters,
    counts,
    trialsEndingSoon,
    prefill,
    staff,
    revenueCents,
    plans,
}: {
    tenants: Paginated<TenantRow>;
    activationMinDate: string;
    filters: TenantFilters;
    counts: Record<TenantView, number>;
    trialsEndingSoon: number;
    prefill: TenantPrefill | null;
    staff: StaffMember[];
    revenueCents: number;
    plans: { value: string; label: string }[];
}) {
    const { auth } = usePage().props;
    const filtered = tenantsFiltered(counts, filters);
    // Support sees the console and enters companies; only the superadmin changes them. The dialog a demo request fills
    // opens from the header only: the empty list's copy starts blank, so the two never open at once.
    const create = (filled: TenantPrefill | null) =>
        auth.isSuperadmin ? (
            <CreateTenantDialog
                // A new request opens it again, filled.
                key={filled?.demo_request_id ?? 'new'}
                prefill={filled}
            />
        ) : null;

    return (
        <>
            <Head title="Empresas" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    title="Empresas"
                    description={companiesSummary(
                        counts.all,
                        trialsEndingSoon,
                        revenueCents,
                    )}
                >
                    {create(prefill)}
                </PageHeader>
                {filtered && (
                    <TenantsToolbar
                        filters={filters}
                        counts={counts}
                        plans={plans}
                        staff={staff}
                    />
                )}
                {tenants.data.length === 0 ? (
                    <TenantsEmpty
                        filtered={filtered}
                        filters={filters}
                        create={create(null)}
                    />
                ) : (
                    <TenantsWorkArea
                        tenants={tenants.data}
                        activationMinDate={activationMinDate}
                        staff={staff}
                    />
                )}
                <Pagination
                    previous="Ver más recientes"
                    next="Ver más antiguas"
                    page={tenants}
                    label="Páginas de empresas"
                />
            </div>
        </>
    );
}
