import { router } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import { useState } from 'react';
import SettingRow from '@/components/humetria/setting-row';
import Switch from '@/components/humetria/switch';
import { Badge } from '@/components/ui/badge';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { centerRulesLine } from '@/lib/attendance/center-rules';
import { centers as allowCenters } from '@/routes/tenant/attendance/policy';
import type { AttendancePolicyProps } from '@/types';

/**
 * «Los centros pueden cambiarla» (criterio 4.1): whether a center may keep its own rule out of zone, of the QR, of the
 * lateness tolerance and of overtime. The owner moves it, saved at once and to the audit trail; everyone else reads it. Off,
 * what the centers kept stays, unapplied.
 */
export default function PolicyCenterRules({
    centerRules,
}: {
    centerRules: AttendancePolicyProps['centerRules'];
}) {
    const tenantSlug = useTenantSlug();
    const [saving, setSaving] = useState(false);
    const toggle = () =>
        router.put(
            allowCenters.url(tenantSlug),
            { allowed: !centerRules.allowed },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );

    return (
        <SettingRow
            icon={Building2}
            title="Los centros pueden cambiarla"
            status={
                <Badge variant={centerRules.allowed ? 'default' : 'secondary'}>
                    {centerRules.allowed ? 'Encendido' : 'Apagado'}
                </Badge>
            }
            description="Deja que cada centro tenga su propia regla de fuera de zona, de QR, de tolerancia y de horas extra. La conservación, la precisión y el personal de confianza siguen siendo de la empresa."
            action={
                centerRules.canChange ? (
                    <Switch
                        checked={centerRules.allowed}
                        aria-label="Los centros pueden cambiarla"
                        disabled={saving}
                        onClick={toggle}
                    />
                ) : undefined
            }
        >
            <p className="text-sm text-pretty text-muted-foreground">
                {centerRulesLine(centerRules)}
            </p>
        </SettingRow>
    );
}
