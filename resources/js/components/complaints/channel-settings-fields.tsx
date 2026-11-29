import { Clock, ScrollText } from 'lucide-react';
import ChannelNumberField from '@/components/complaints/channel-number-field';
import InputError from '@/components/humetria/input-error';
import SettingRow from '@/components/humetria/setting-row';
import { Textarea } from '@/components/ui/textarea';
import type { ChannelBounds, ChannelSettings } from '@/types';

/** The written procedure of the channel and its deadlines: the fields of activating it and of changing it. */
export default function ChannelSettingsFields({
    settings,
    bounds,
    errors,
}: {
    settings: ChannelSettings;
    bounds: ChannelBounds;
    errors: Partial<Record<string, string>>;
}) {
    return (
        <>
            <SettingRow
                icon={ScrollText}
                title="Procedimiento"
                description="Cómo se atiende una queja. Las personas lo leen antes de presentarla. Es un modelo: ajústalo a lo que tu empresa de verdad hace."
            >
                <Textarea
                    name="procedure"
                    aria-label="Procedimiento de atención"
                    defaultValue={settings.procedure}
                    rows={10}
                    aria-invalid={
                        errors['procedure'] === undefined ? undefined : true
                    }
                />
                <InputError message={errors['procedure']} />
            </SettingRow>
            <SettingRow
                icon={Clock}
                title="Plazos y conservación"
                description="Son criterios de Humetría, no plazos de la norma: sirven de recordatorio para quien atiende y se muestran a las personas."
            >
                <div className="grid gap-4 sm:grid-cols-3">
                    <ChannelNumberField
                        name="acknowledge_within_days"
                        label="Acusar recibo en (días)"
                        value={settings.acknowledgeWithinDays}
                        bound={bounds.acknowledgeWithinDays}
                        error={errors['acknowledge_within_days']}
                    />
                    <ChannelNumberField
                        name="resolve_within_days"
                        label="Responder en (días)"
                        value={settings.resolveWithinDays}
                        bound={bounds.resolveWithinDays}
                        error={errors['resolve_within_days']}
                    />
                    <ChannelNumberField
                        name="retention_months"
                        label="Conservar tras el cierre (meses)"
                        value={settings.retentionMonths}
                        bound={bounds.retentionMonths}
                        error={errors['retention_months']}
                    />
                </div>
            </SettingRow>
        </>
    );
}
