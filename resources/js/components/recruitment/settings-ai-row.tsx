import { Form } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import SettingRow from '@/components/humetria/setting-row';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/recruitment/settings';

/**
 * The AI that helps with vacancies and CVs: the company's switch, which only counts while the AI is available to it (Humi on
 * and with budget left this month).
 */
export default function SettingsAiRow({
    enabled,
    available,
    canManage,
}: {
    enabled: boolean;
    available: boolean;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const status = !available ? (
        <Badge variant="outline">No disponible</Badge>
    ) : enabled ? (
        <Badge>Encendida</Badge>
    ) : (
        <Badge variant="secondary">Apagada</Badge>
    );

    return (
        <SettingRow
            icon={Sparkles}
            title="IA de apoyo"
            status={status}
            description={
                available
                    ? 'Analiza vacantes, propone preguntas y evalúa CVs sin nombre ni datos personales. Nunca mueve ni rechaza a nadie. También se apaga por vacante.'
                    : 'Humi está apagado para tu empresa o ya usó su presupuesto de este mes: mientras tanto la IA no ayuda en reclutamiento.'
            }
            action={
                canManage && (
                    <Form
                        {...update.form(tenantSlug)}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="ai_enabled"
                                    value={enabled ? '0' : '1'}
                                />
                                <Button
                                    type="submit"
                                    variant="outline"
                                    disabled={processing}
                                >
                                    {processing && <Spinner />}
                                    {enabled ? 'Apagar IA' : 'Encender IA'}
                                </Button>
                            </>
                        )}
                    </Form>
                )
            }
        />
    );
}
