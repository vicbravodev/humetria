import { MessageCircle } from 'lucide-react';
import SettingRow from '@/components/humetria/setting-row';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { CandidateStatusProps } from '@/types';

/**
 * «Avisos por WhatsApp» (C-06): only the person accepts them, here or in the form, and takes them back when they want.
 * Without a mobile there is nothing to accept.
 */
export default function CandidateWhatsAppConsent({
    whatsApp,
    disabled,
    onChoose,
}: {
    whatsApp: CandidateStatusProps['whatsApp'];
    disabled: boolean;
    onChoose: (given: boolean) => void;
}) {
    if (!whatsApp.hasMobile && !whatsApp.given) {
        return null;
    }

    return (
        <SettingRow
            icon={MessageCircle}
            title="Avisos por WhatsApp"
            status={
                whatsApp.given ? (
                    <Badge>Aceptados</Badge>
                ) : (
                    <Badge variant="secondary">Sin aceptar</Badge>
                )
            }
            description="Avisos de esta postulación (novedades, entrevistas y propuestas) a su celular. También puede darse de baja respondiendo STOP."
            action={
                <Button
                    variant="outline"
                    className="max-md:h-12 max-md:text-base"
                    disabled={disabled}
                    onClick={() => onChoose(!whatsApp.given)}
                >
                    {whatsApp.given
                        ? 'Ya no quiero avisos por WhatsApp'
                        : 'Quiero avisos por WhatsApp'}
                </Button>
            }
        />
    );
}
