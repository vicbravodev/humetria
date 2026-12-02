import { Form } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import PhoneInput from '@/components/humetria/phone-input';
import SwitchField from '@/components/humetria/switch-field';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { askBrowserNotices, browserNoticesBlocked } from '@/lib/conversations';
import { notices as noticesRoute } from '@/routes/conversations';
import type { NoticePreferences } from '@/types';

/**
 * «Mis avisos»: email, the browser and WhatsApp, each on or off, and the phone WhatsApp goes to. Turning the browser on asks
 * for its permission right then; a browser that blocked it says so.
 */
export default function NoticesForm({
    notices,
    onSaved,
}: {
    notices: NoticePreferences;
    onSaved: () => void;
}) {
    const [blocked, setBlocked] = useState(
        notices.browser && browserNoticesBlocked(),
    );
    const browserChanged = (on: boolean) => {
        setBlocked(false);

        if (on) {
            void askBrowserNotices().then((granted) => setBlocked(!granted));
        }
    };

    return (
        <Form
            {...noticesRoute.form()}
            options={{ preserveScroll: true, preserveState: true }}
            onSuccess={onSaved}
            className="flex flex-col gap-4"
        >
            {({ processing, errors }) => (
                <>
                    <SwitchField
                        id="notices-email"
                        name="email"
                        label="Correo"
                        hint="Dice de qué empresa es, sin el mensaje."
                        defaultChecked={notices.email}
                    />
                    <SwitchField
                        id="notices-browser"
                        name="browser"
                        label="Navegador"
                        hint="Mientras tengas la consola abierta."
                        defaultChecked={notices.browser}
                        onCheckedChange={browserChanged}
                    />
                    {blocked && (
                        <p className="text-caption text-muted-foreground">
                            Tu navegador tiene bloqueados los avisos de esta
                            página: actívalos en su configuración.
                        </p>
                    )}
                    {notices.whatsapp_offered && (
                        <>
                            <SwitchField
                                id="notices-whatsapp"
                                name="whatsapp"
                                label="WhatsApp"
                                hint={
                                    notices.whatsapp_approved
                                        ? 'Cada aviso puede tener costo.'
                                        : 'Cada aviso puede tener costo. Empiezan a llegar cuando Meta apruebe su plantilla.'
                                }
                                defaultChecked={notices.whatsapp}
                            />
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="notices-phone">
                                    Mi celular
                                </Label>
                                <PhoneInput
                                    id="notices-phone"
                                    name="whatsapp_phone"
                                    defaultValue={notices.whatsapp_phone}
                                    invalid={
                                        errors['whatsapp_phone'] !== undefined
                                    }
                                />
                                <InputError
                                    message={errors['whatsapp_phone']}
                                />
                            </div>
                        </>
                    )}
                    <Button
                        type="submit"
                        loading={processing}
                        className="self-end"
                    >
                        Guardar avisos
                    </Button>
                </>
            )}
        </Form>
    );
}
