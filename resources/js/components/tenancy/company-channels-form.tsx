import { Form, usePage } from '@inertiajs/react';
import { Mail } from 'lucide-react';
import ChoiceField from '@/components/humetria/choice-field';
import InputError from '@/components/humetria/input-error';
import ChannelToggleRow from '@/components/tenancy/channel-toggle-row';
import WhatsAppChannelRow from '@/components/tenancy/whatsapp-channel-row';
import { Button } from '@/components/ui/button';
import { useChannelsChoice } from '@/hooks/use-channels-choice';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { channelsPayload } from '@/lib/channels';
import { update } from '@/routes/tenant/channels';
import type { CompanyChannelsPage } from '@/types';

/** The channels through which the company's people are written to: each on or off, which goes first and what WhatsApp adds. */
export default function CompanyChannelsForm({
    page,
}: {
    page: CompanyChannelsPage;
}) {
    const tenantSlug = useTenantSlug();
    // Whoever works as the owner only reads: the save is the owner's alone (ChannelsNotices says so).
    const { impersonator } = usePage().props;
    const { choice, change } = useChannelsChoice(page);
    const both =
        choice.mail &&
        choice.whatsapp &&
        page.whatsAppAvailable &&
        page.hasPlan;

    return (
        <Form
            {...update.form(tenantSlug)}
            transform={() => channelsPayload(choice)}
            options={{ preserveScroll: true }}
            className="flex flex-col gap-6 card p-6"
        >
            {({ processing, errors, recentlySuccessful }) => (
                <>
                    <fieldset className="flex flex-col gap-3">
                        <legend className="mb-3 text-card-title">
                            Canales activos
                        </legend>
                        <div className="overflow-hidden card">
                            <ChannelToggleRow
                                id="channel-mail"
                                mark={<Mail aria-hidden className="size-5" />}
                                name="Correo"
                                about="El canal de siempre: sin costo adicional."
                                checked={choice.mail}
                                onChange={(mail) => change({ mail })}
                            />
                            {page.whatsAppAvailable && (
                                <WhatsAppChannelRow
                                    page={page}
                                    choice={choice}
                                    onChange={change}
                                    errors={errors}
                                />
                            )}
                        </div>
                        <InputError message={errors['mail_enabled']} />
                        {page.whatsAppAvailable && (
                            <p className="text-sm text-muted-foreground">
                                Activa uno o los dos. {page.costNotice}
                            </p>
                        )}
                    </fieldset>
                    {both && (
                        <ChoiceField
                            name="preferred"
                            legend="Canal preferido"
                            hint="Cada persona recibe su invitación por un solo canal: el primero para el que tenemos su dato. Si WhatsApp falla, le llega por correo."
                            options={[
                                {
                                    value: 'mail' as const,
                                    label: 'Correo primero',
                                },
                                {
                                    value: 'whatsapp' as const,
                                    label: 'WhatsApp primero',
                                },
                            ]}
                            value={choice.preferred}
                            onChange={(preferred) => change({ preferred })}
                            error={errors['preferred']}
                        />
                    )}
                    {impersonator === null && (
                        <div className="flex justify-end border-t pt-4">
                            <Button
                                loading={processing}
                                done={recentlySuccessful}
                            >
                                Guardar
                            </Button>
                        </div>
                    )}
                </>
            )}
        </Form>
    );
}
