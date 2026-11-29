import { Head, Link, usePage } from '@inertiajs/react';
import { ShieldCheck, UserPlus } from 'lucide-react';
import Pagination from '@/components/humetria/pagination';
import CompanySettingsFrame from '@/components/company-settings-frame';
import PageHeader from '@/components/humetria/page-header';
import MembersEmpty from '@/components/tenancy/members-empty';
import MembersTable from '@/components/tenancy/members-table';
import MembersToolbar from '@/components/tenancy/members-toolbar';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { create } from '@/routes/tenant/members/invitations';
import { index as rolesIndex } from '@/routes/tenant/roles';
import type {
    MemberInvitationRow,
    MemberRow,
    MembersFilters,
    Paginated,
    RoleOption,
} from '@/types';

export default function Members({
    filters,
    members,
    invitations,
    roles,
}: {
    filters: MembersFilters;
    members: Paginated<MemberRow>;
    invitations: Paginated<MemberInvitationRow>;
    roles: RoleOption[];
}) {
    // Always set here: this page only exists inside a company.
    const { tenant } = usePage().props;
    const tradeName = tenant?.trade_name ?? '';
    const tenantSlug = useTenantSlug();
    const shown = filters.view === 'members' ? members : invitations;

    return (
        <CompanySettingsFrame>
            <Head title="Usuarios" />
            <div className="flex w-full flex-col gap-8">
                <PageHeader
                    caption="Configuración"
                    title="Usuarios"
                    description={`Quién entra a Humetría por ${tradeName} y qué puede hacer.`}
                >
                    <Button variant="outline" asChild>
                        <Link href={rolesIndex(tenantSlug)}>
                            <ShieldCheck aria-hidden />
                            Roles y permisos
                        </Link>
                    </Button>
                    <Button asChild data-tour="invite-member">
                        <Link href={create(tenantSlug)}>
                            <UserPlus aria-hidden />
                            Invitar
                        </Link>
                    </Button>
                </PageHeader>
                <MembersToolbar
                    filters={filters}
                    counts={{
                        members: members.total,
                        invitations: invitations.total,
                    }}
                />
                {shown.total === 0 ? (
                    <MembersEmpty filters={filters} />
                ) : (
                    <div className="flex flex-col gap-3">
                        <MembersTable
                            members={
                                filters.view === 'members' ? members.data : []
                            }
                            invitations={
                                filters.view === 'invitations'
                                    ? invitations.data
                                    : []
                            }
                            roles={roles}
                        />
                        {filters.view === 'members' ? (
                            <Pagination
                                page={members}
                                label="Páginas de usuarios"
                                pinned={false}
                            />
                        ) : (
                            <Pagination
                                previous="Ver más recientes"
                                next="Ver más antiguas"
                                page={invitations}
                                label="Páginas de invitaciones"
                                pinned={false}
                            />
                        )}
                    </div>
                )}
            </div>
        </CompanySettingsFrame>
    );
}
