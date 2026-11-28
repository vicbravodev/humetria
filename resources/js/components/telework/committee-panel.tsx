import { FileText, ShieldCheck, Users } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import Notice from '@/components/humetria/notice';
import AssignMemberForm from '@/components/telework/assign-member-form';
import CommitteeMembersTable from '@/components/telework/committee-members-table';
import RegisterCommitteeForm from '@/components/telework/register-committee-form';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { act } from '@/routes/tenant/telework/committee';
import type { Committee, CommitteePerson } from '@/types';

/**
 * The Comisión of one center, in the state it is: not registered yet (its first step), registered without anyone on it, or
 * with its people (pantallas: Usuarios, Ajustes).
 */
export default function CommitteePanel({
    workCenterId,
    committee,
    candidates,
    canManage,
}: {
    workCenterId: string;
    committee: Committee | null;
    candidates: CommitteePerson[];
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    if (committee === null) {
        return canManage ? (
            <div className="card p-6">
                <RegisterCommitteeForm
                    workCenterId={workCenterId}
                    candidates={candidates}
                />
            </div>
        ) : (
            <EmptyState
                icon={ShieldCheck}
                title="Este centro aún no tiene Comisión"
            >
                Recursos Humanos la registra primero; después la Comisión revisa
                la lista de verificación.
            </EmptyState>
        );
    }

    return (
        <div className="flex flex-col gap-4">
            {committee.members.length === 0 ? (
                <EmptyState
                    icon={Users}
                    title="La Comisión no tiene integrantes"
                    {...(canManage
                        ? {
                              action: (
                                  <AssignMemberForm
                                      workCenterId={workCenterId}
                                      candidates={candidates}
                                  />
                              ),
                          }
                        : {})}
                >
                    {canManage
                        ? 'Agrega al menos a una persona para que el centro vuelva a tener una Comisión activa.'
                        : 'Recursos Humanos debe agregar a una persona para que el centro vuelva a tener una Comisión activa.'}
                </EmptyState>
            ) : (
                <CommitteeMembersTable
                    workCenterId={workCenterId}
                    members={committee.members}
                    canManage={canManage}
                />
            )}
            {canManage && committee.members.length > 0 && (
                <div className="card p-5">
                    <AssignMemberForm
                        workCenterId={workCenterId}
                        candidates={candidates}
                    />
                </div>
            )}
            {committee.hasAct && (
                <a
                    href={
                        act({
                            tenant: tenantSlug,
                            workCenter: workCenterId,
                        }).url
                    }
                    target="_blank"
                    rel="noreferrer"
                    className="flex min-h-11 w-fit items-center gap-2 rounded-sm text-sm font-medium text-primary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                >
                    <FileText aria-hidden="true" className="size-[18px]" />
                    Ver el acta de constitución (PDF)
                </a>
            )}
            {!committee.hasAct && (
                <Notice>
                    <strong>Sin acta en PDF.</strong> La Comisión quedó
                    registrada solo con la fecha del acta.
                </Notice>
            )}
        </div>
    );
}
