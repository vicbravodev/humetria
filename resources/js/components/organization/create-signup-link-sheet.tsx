import { Link2 } from 'lucide-react';
import { useState } from 'react';
import FormField from '@/components/form-field';
import Combobox from '@/components/humetria/combobox';
import FormSheet from '@/components/humetria/form-sheet';
import SwitchField from '@/components/humetria/switch-field';
import SignupLinkChoiceField from '@/components/organization/signup-link-choice-field';
import SignupLinkFacts from '@/components/organization/signup-link-facts';
import { Button } from '@/components/ui/button';
import { SheetTrigger } from '@/components/ui/sheet';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { serverSource } from '@/lib/server-options';
import { options as areaOptions } from '@/routes/tenant/areas';
import { centers, store } from '@/routes/tenant/employees/signup-links';

const NO_AREA = { value: '', label: 'Sin área fija' };

/**
 * «Crear enlace»: a link for one work center with no live link, with an area every request brings or none, and a
 * keyword the person says in person when the poster hangs where anyone may see it (pantalla CrearEnlace).
 */
export default function CreateSignupLinkSheet({
    days,
    invitesByWhatsApp,
}: {
    days: number;
    invitesByWhatsApp: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);
    const [askKeyword, setAskKeyword] = useState(false);

    return (
        <FormSheet
            open={open}
            onOpenChange={(isOpen) => {
                setOpen(isOpen);
                setAskKeyword(false);
            }}
            title="Crear enlace de alta"
            description="Tu personal llena sus datos desde el enlace o el QR. Nadie entra hasta que apruebes su solicitud."
            form={store.form(tenantSlug)}
            submit="Crear enlace"
            trigger={
                <SheetTrigger asChild>
                    <Button>
                        <Link2 />
                        Crear enlace
                    </Button>
                </SheetTrigger>
            }
        >
            {(errors) => (
                <div className="flex flex-col gap-6">
                    <SignupLinkChoiceField
                        id="signup-link-center"
                        name="work_center_id"
                        label="Centro de trabajo"
                        hint="Solo aparecen los centros sin enlace activo. Uno vencido se renueva desde la lista."
                        error={errors['work_center_id']}
                    >
                        {(field) => (
                            <Combobox
                                id="signup-link-center"
                                source={serverSource(centers.url(tenantSlug))}
                                defaultValue={undefined}
                                placeholder="Elige uno"
                                {...field}
                            />
                        )}
                    </SignupLinkChoiceField>
                    <SignupLinkChoiceField
                        id="signup-link-area"
                        name="area_id"
                        label="Área"
                        hint="Si eliges una, todas las solicitudes llegan con esa área. Si no, la pones tú al aprobar."
                        optional
                        error={errors['area_id']}
                    >
                        {(field) => (
                            <Combobox
                                id="signup-link-area"
                                source={serverSource(
                                    areaOptions.url(tenantSlug),
                                    [NO_AREA],
                                )}
                                defaultValue={NO_AREA}
                                placeholder="Sin área fija"
                                {...field}
                            />
                        )}
                    </SignupLinkChoiceField>
                    <SwitchField
                        id="signup-link-ask-keyword"
                        name="ask_keyword"
                        label="Pedir una palabra clave"
                        hint="Úsala si el cartel queda a la vista de gente que no trabaja aquí. La dices en persona."
                        defaultChecked={false}
                        onCheckedChange={setAskKeyword}
                    />
                    {askKeyword && (
                        <FormField
                            idPrefix="signup-link"
                            name="keyword"
                            label="Palabra clave"
                            hint="Una sola palabra, fácil de decir en voz alta. La vuelves a ver en la lista de enlaces."
                            autoComplete="off"
                            maxLength={20}
                            required
                            className="caps"
                            error={errors['keyword']}
                        />
                    )}
                    <SignupLinkFacts
                        days={days}
                        invitesByWhatsApp={invitesByWhatsApp}
                    />
                </div>
            )}
        </FormSheet>
    );
}
