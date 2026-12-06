import { Link } from '@inertiajs/react';
import { CalendarCheck } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import RecordHero from '@/components/leave/record-hero';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { firstPeriodText, openStatement } from '@/lib/leave/record';
import { index as employees } from '@/routes/tenant/employees';
import { show as importBalances } from '@/routes/tenant/vacations/import';
import type {
    LeaveFirstPeriod,
    LeaveRecordPeriod,
    LeaveRecordPerson,
    LeaveRecordStatement,
} from '@/types';

/** The current period of the person as the protagonist; with none, why (no start date, or no anniversary yet) and the way on. */
export default function RecordCurrent({
    person,
    current,
    advanced,
    waiting,
    statements,
    canManage,
    first,
}: {
    person: LeaveRecordPerson;
    current: LeaveRecordPeriod | undefined;
    advanced: number;
    waiting: number;
    statements: LeaveRecordStatement[];
    canManage: boolean;
    first: LeaveFirstPeriod | null;
}) {
    const tenantSlug = useTenantSlug();

    if (current !== undefined) {
        return (
            <RecordHero
                period={current}
                advanced={advanced}
                waiting={waiting}
                open={openStatement(statements)}
                canManage={canManage}
                personId={person.id}
            />
        );
    }

    if (person.startedOn !== null) {
        return (
            <EmptyState
                icon={CalendarCheck}
                title="Aún no tiene periodos"
                {...(canManage
                    ? {
                          action: (
                              <Button asChild variant="outline">
                                  <Link href={importBalances.url(tenantSlug)}>
                                      Cargar saldos iniciales
                                  </Link>
                              </Button>
                          ),
                      }
                    : {})}
            >
                {first === null
                    ? 'El primero se otorga en su primer aniversario, o al cargar sus saldos iniciales.'
                    : firstPeriodText(first)}
            </EmptyState>
        );
    }

    return (
        <EmptyState
            icon={CalendarCheck}
            title="Falta su fecha de ingreso"
            {...(canManage
                ? {
                      action: (
                          <Button asChild variant="outline">
                              <Link
                                  href={employees.url(tenantSlug, {
                                      query: { q: person.name },
                                  })}
                              >
                                  Capturar la fecha
                              </Link>
                          </Button>
                      ),
                  }
                : {})}
        >
            Sin ella no se le otorgan días de vacaciones.
        </EmptyState>
    );
}
