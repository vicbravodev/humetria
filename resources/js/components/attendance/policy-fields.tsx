import { QrCode } from 'lucide-react';
import PolicyNumbers from '@/components/attendance/policy-numbers';
import PolicyOutOfZone from '@/components/attendance/policy-out-of-zone';
import PolicyOvertime from '@/components/attendance/policy-overtime';
import PolicySwitch from '@/components/attendance/policy-switch';
import SettingRow from '@/components/humetria/setting-row';
import type { AttendancePolicy } from '@/types';

/** The settings of the policy, each with its icon: what they hold is `draft`, what changes goes to `onChange`. */
export default function PolicyFields({
    draft,
    onChange,
    errors,
    legalCapHours,
}: {
    draft: AttendancePolicy;
    onChange: (patch: Partial<AttendancePolicy>) => void;
    errors: Partial<Record<string, string>>;
    legalCapHours: number;
}) {
    return (
        <>
            <PolicyOutOfZone
                value={draft.outOfZone}
                onChange={(outOfZone) => onChange({ outOfZone })}
                error={errors['out_of_zone']}
            />
            <SettingRow
                icon={QrCode}
                title="Cómo se marca"
                description="La pantalla del QR prueba que la persona está en el centro. El personal de confianza puede marcar sin ella, desde su navegador, si lo permites."
            >
                <PolicySwitch
                    name="require_qr_onsite"
                    label="Pedir el QR al entrar y al salir"
                    hint="Escanea el código de la pantalla del centro además de su ubicación."
                    checked={draft.requireQrOnsite}
                    onChange={(requireQrOnsite) =>
                        onChange({ requireQrOnsite })
                    }
                />
                <PolicySwitch
                    name="require_qr_breaks"
                    label="Pedir el QR también en la comida"
                    hint="Apagado, la salida a comer y el regreso se marcan con la ubicación. En un centro sin zonas el QR siempre se pide."
                    checked={draft.requireQrBreaks}
                    onChange={(requireQrBreaks) =>
                        onChange({ requireQrBreaks })
                    }
                />
                <PolicySwitch
                    name="trusted_may_use_browser"
                    label="El personal de confianza puede marcar desde su navegador"
                    hint="Sin QR ni zona: queda como evidencia de navegador de confianza."
                    checked={draft.trustedMayUseBrowser}
                    onChange={(trustedMayUseBrowser) =>
                        onChange({ trustedMayUseBrowser })
                    }
                />
            </SettingRow>
            <PolicyNumbers draft={draft} onChange={onChange} errors={errors} />
            <PolicyOvertime
                draft={draft}
                onChange={onChange}
                errors={errors}
                legalCapHours={legalCapHours}
            />
        </>
    );
}
