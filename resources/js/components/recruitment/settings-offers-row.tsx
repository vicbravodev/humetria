import { Banknote } from 'lucide-react';
import { useState } from 'react';
import ChoiceField from '@/components/humetria/choice-field';
import FormDialog from '@/components/humetria/form-dialog';
import SettingRow from '@/components/humetria/setting-row';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/recruitment/settings';

const OPTIONS = [
    { value: '0', label: 'Solo fuera de rango' },
    { value: '1', label: 'Siempre' },
];

/** When an offer asks for approval before it is sent: only with a salary outside the vacancy's range, or always. */
export default function SettingsOffersRow({
    always,
    canManage,
}: {
    always: boolean;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);
    const [choice, setChoice] = useState(always ? '1' : '0');

    return (
        <SettingRow
            icon={Banknote}
            title="Aprobación de ofertas"
            status={
                <Badge variant="secondary">
                    {always ? 'Siempre' : 'Solo fuera de rango'}
                </Badge>
            }
            description="Una oferta pide aprobación cuando su salario sale del rango de la vacante. Puedes pedirla siempre."
            action={
                canManage && (
                    <Button variant="outline" onClick={() => setOpen(true)}>
                        Cambiar
                    </Button>
                )
            }
        >
            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title="Aprobación de ofertas"
                description="Quien aprueba ofertas la revisa antes de que llegue al candidato."
                form={update.form(tenantSlug)}
                submit="Guardar"
            >
                {(errors) => (
                    <ChoiceField
                        name="offers_always_need_approval"
                        legend="Pedir aprobación"
                        options={OPTIONS}
                        value={choice}
                        onChange={setChoice}
                        error={errors['offers_always_need_approval']}
                    />
                )}
            </FormDialog>
        </SettingRow>
    );
}
