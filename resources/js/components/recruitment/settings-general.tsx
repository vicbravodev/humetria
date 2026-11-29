import { Clock, Mail, Users } from 'lucide-react';
import SettingsAiRow from '@/components/recruitment/settings-ai-row';
import SettingsNoticeRow from '@/components/recruitment/settings-notice-row';
import SettingsNumberRow from '@/components/recruitment/settings-number-row';
import SettingsOffersRow from '@/components/recruitment/settings-offers-row';
import SettingsStatementRow from '@/components/recruitment/settings-statement-row';
import { delayLabel, monthsLabel } from '@/lib/recruitment/settings-labels';
import type { RecruitmentSettingsData } from '@/types';

/** What holds for every vacancy: the privacy notice, how long data is kept, the AI, the offers and the rejection email. */
export default function SettingsGeneral({
    settings,
    aiAvailable,
    canManage,
}: {
    settings: RecruitmentSettingsData;
    aiAvailable: boolean;
    canManage: boolean;
}) {
    const retention = monthsLabel(settings.retentionMonths);

    return (
        <div className="flex max-w-[960px] flex-col gap-7 card p-6 [&>section:first-child]:border-t-0 [&>section:first-child]:pt-0">
            <SettingsNoticeRow
                notice={settings.privacyNotice}
                version={settings.privacyNoticeVersion}
                canManage={canManage}
            />
            <SettingsNumberRow
                icon={Clock}
                title="Cuánto se guardan los datos"
                badge={retention}
                description={`Al cerrar el proceso de alguien no contratado, sus datos se bloquean a los ${retention} y se borran ${settings.blockDays} días después, con su CV.`}
                field="retention_months"
                label="Meses"
                value={settings.retentionMonths}
                min={1}
                max={60}
                canManage={canManage}
            />
            <SettingsNumberRow
                icon={Users}
                title="Bolsa de talento"
                badge={monthsLabel(settings.talentPoolMonths)}
                description="Solo con el permiso de la persona. 30 días antes de vencer le pedimos por correo que lo renueve."
                field="talent_pool_months"
                label="Meses"
                value={settings.talentPoolMonths}
                min={6}
                max={60}
                canManage={canManage}
            />
            <SettingsAiRow
                enabled={settings.aiEnabled}
                available={aiAvailable}
                canManage={canManage}
            />
            <SettingsOffersRow
                always={settings.offersAlwaysNeedApproval}
                canManage={canManage}
            />
            <SettingsNumberRow
                icon={Mail}
                title="Correo de rechazo"
                badge={delayLabel(settings.rejectionDelayHours)}
                description="Sale con retraso para que puedas deshacer una decisión antes de que llegue."
                field="rejection_delay_hours"
                label="Horas de espera"
                value={settings.rejectionDelayHours}
                min={0}
                max={72}
                canManage={canManage}
            />
            <SettingsStatementRow
                statement={settings.nonDiscriminationStatement}
            />
        </div>
    );
}
