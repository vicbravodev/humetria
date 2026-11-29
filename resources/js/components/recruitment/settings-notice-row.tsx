import { FileText } from 'lucide-react';
import { useState } from 'react';
import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import SettingRow from '@/components/humetria/setting-row';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import SettingsTextPreview from '@/components/recruitment/settings-text-preview';
import { Textarea } from '@/components/ui/textarea';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/recruitment/settings';

/** The privacy notice the candidates accept, with its version: edited in a side panel, or read in place by whoever only reads. */
export default function SettingsNoticeRow({
    notice,
    version,
    canManage,
}: {
    notice: string | null;
    version: number;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);

    return (
        <SettingRow
            icon={FileText}
            title="Aviso de privacidad para candidatos"
            status={<Badge variant="success">Versión {version}</Badge>}
            description="Lo acepta cada persona al postularse. Si lo cambias, las postulaciones nuevas aceptan la versión nueva y las anteriores conservan la suya."
            action={
                <Button
                    variant="outline"
                    aria-expanded={canManage ? undefined : open}
                    aria-controls={
                        canManage ? undefined : 'privacy-notice-text'
                    }
                    onClick={() => setOpen(!open)}
                >
                    {canManage
                        ? 'Editar aviso'
                        : open
                          ? 'Ocultar aviso'
                          : 'Ver aviso'}
                </Button>
            }
        >
            {!canManage && open && (
                <SettingsTextPreview
                    id="privacy-notice-text"
                    text={notice ?? ''}
                />
            )}
            {canManage && (
                <FormSheet
                    open={open}
                    onOpenChange={setOpen}
                    title="Aviso de privacidad para candidatos"
                    description="Completa el domicilio y el correo de contacto de tu empresa. Al guardar un texto distinto, sube la versión."
                    form={update.form(tenantSlug)}
                    submit="Guardar aviso"
                >
                    {(errors) => (
                        <div className="grid gap-2">
                            <Label htmlFor="privacy-notice">
                                Texto del aviso
                            </Label>
                            <Textarea
                                id="privacy-notice"
                                name="privacy_notice"
                                rows={22}
                                defaultValue={notice ?? ''}
                                aria-invalid={
                                    errors['privacy_notice'] !== undefined ||
                                    undefined
                                }
                            />
                            <InputError message={errors['privacy_notice']} />
                        </div>
                    )}
                </FormSheet>
            )}
        </SettingRow>
    );
}
