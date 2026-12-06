import { Head, Link, setLayoutProps } from '@inertiajs/react';
import PolicyCenterRules from '@/components/attendance/policy-center-rules';
import PolicyForm from '@/components/attendance/policy-form';
import PageHeader from '@/components/humetria/page-header';
import ReadOnlyNotice from '@/components/humetria/read-only-notice';
import { Badge } from '@/components/ui/badge';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { attendanceTrail } from '@/lib/attendance/trail';
import { fieldCentersLine } from '@/lib/attendance/center-state';
import { centers } from '@/routes/tenant/attendance';
import type { AttendancePolicyProps } from '@/types';

/** The company's policy of the registro (pantalla Ajustes: one setting per row, its icon, what it does, the save at the end). */
export default function AttendancePolicyPage({
    policy,
    legalOvertimeCapHours,
    saved,
    canManage,
    fieldCenters,
    centerRules,
}: AttendancePolicyProps) {
    const tenantSlug = useTenantSlug();
    setLayoutProps({
        breadcrumbs: attendanceTrail('Política'),
    });

    return (
        <>
            <Head title="Política · Asistencia" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    caption="Toda la empresa"
                    title="Política"
                    status={
                        saved ? undefined : (
                            <Badge variant="secondary">Valores de inicio</Badge>
                        )
                    }
                    description={
                        canManage
                            ? 'La base de cómo marcan las personas de tus centros y cuánto se conserva su registro. Cada cambio queda en la bitácora.'
                            : 'La base de cómo marcan las personas de los centros y cuánto se conserva su registro. Solo el dueño y RH la cambian.'
                    }
                />
                <p className="-mt-4 text-sm text-pretty text-muted-foreground">
                    {fieldCentersLine(fieldCenters)}{' '}
                    <Link
                        href={centers(tenantSlug)}
                        className="font-medium text-primary underline underline-offset-4"
                    >
                        Cómo marca cada centro
                    </Link>
                </p>
                {!canManage && <ReadOnlyNotice />}
                <PolicyForm
                    key={JSON.stringify(policy)}
                    policy={policy}
                    legalCapHours={legalOvertimeCapHours}
                    canManage={canManage}
                >
                    <PolicyCenterRules centerRules={centerRules} />
                </PolicyForm>
            </div>
        </>
    );
}
