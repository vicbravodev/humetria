import InputError from '@/components/humetria/input-error';
import Notice from '@/components/humetria/notice';
import ChannelToggleRow from '@/components/tenancy/channel-toggle-row';
import WhatsAppCapField from '@/components/tenancy/whatsapp-cap-field';
import WhatsAppMark from '@/components/tenancy/whatsapp-mark';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { needsConsent } from '@/lib/channels';
import type { ChannelChoice } from '@/lib/channels';
import type { CompanyChannelsPage } from '@/types';

/**
 * WhatsApp in «Canales activos»: on or off and, when on, inside the same group, the monthly cap with the most it costs and
 * the words the owner accepts. Without a plan it cannot be turned on, and says why.
 */
export default function WhatsAppChannelRow({
    page,
    choice,
    onChange,
    errors,
}: {
    page: CompanyChannelsPage;
    choice: ChannelChoice;
    onChange: (part: Partial<ChannelChoice>) => void;
    errors: Record<string, string>;
}) {
    const blocked = !page.hasPlan;
    const on = choice.whatsapp && !blocked;

    return (
        <div className="border-t">
            <ChannelToggleRow
                id="channel-whatsapp"
                mark={<WhatsAppMark className="size-5" />}
                name="WhatsApp"
                about="Al celular de tu gente, desde el número de Humetría. Cada mensaje aceptado se cobra en tu estado de cuenta."
                checked={on}
                disabled={blocked}
                onChange={(whatsapp) => onChange({ whatsapp })}
            />
            <div className="flex flex-col gap-4 px-5 pb-4 empty:hidden">
                {blocked && (
                    <Notice>
                        <strong>Activa un plan para usar WhatsApp.</strong>
                    </Notice>
                )}
                <InputError message={errors['whatsapp_enabled']} />
            </div>
            {on && (
                <div className="flex flex-col gap-4 border-t bg-muted px-5 py-4 sm:pl-19">
                    <WhatsAppCapField
                        page={page}
                        cap={choice.cap}
                        onChange={(cap) => onChange({ cap })}
                        error={errors['whatsapp_monthly_cap']}
                    />
                    {needsConsent(page, choice) && (
                        <div className="flex items-start gap-3 rounded-lg border bg-card p-4">
                            <Checkbox
                                id="channel-consent"
                                checked={choice.accepted}
                                onCheckedChange={(next) =>
                                    onChange({ accepted: next === true })
                                }
                                aria-invalid={
                                    errors['consent_accepted'] === undefined
                                        ? undefined
                                        : true
                                }
                                className="mt-0.5"
                            />
                            <div className="grid gap-1">
                                <Label htmlFor="channel-consent">
                                    Acepto el aviso
                                </Label>
                                <p className="text-sm text-pretty text-muted-foreground">
                                    {page.consent.text}
                                </p>
                                <InputError
                                    message={errors['consent_accepted']}
                                />
                            </div>
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}
