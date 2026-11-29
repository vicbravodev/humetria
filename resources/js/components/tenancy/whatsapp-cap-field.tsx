import { useState } from 'react';
import FormField from '@/components/form-field';
import PillChoice from '@/components/humetria/pill-choice';
import { MAX_CAP, capCost, capOptions, capPick } from '@/lib/channels';
import type { CompanyChannelsPage } from '@/types';

/**
 * How many WhatsApp messages a month at most: the plan's ceiling, twice or five times it, or «Otro» to write one, each
 * with the most the month would cost (every accepted message is charged). A number is never typed by default, so no one leaves an absurd one by mistake.
 */
export default function WhatsAppCapField({
    page,
    cap,
    onChange,
    error,
}: {
    page: CompanyChannelsPage;
    cap: string;
    onChange: (cap: string) => void;
    error?: string | undefined;
}) {
    const { quota, used } = page.whatsAppQuota;
    const [other, setOther] = useState(
        () => capPick(cap, quota, false) === 'other',
    );
    const pick = capPick(cap, quota, other);
    const typed = Number(cap.trim());
    const limit =
        pick === 'plan' ? quota : Number.isInteger(typed) ? typed : null;

    return (
        <div className="flex flex-col gap-3">
            <PillChoice
                name="whatsapp_cap"
                legend="Tope de mensajes al mes"
                options={capOptions(quota)}
                value={pick}
                onChange={(value) => {
                    setOther(value === 'other');
                    onChange(
                        value === 'plan' || value === 'other' ? '' : value,
                    );
                }}
            />
            {pick === 'other' && (
                <FormField
                    name="whatsapp_monthly_cap"
                    label="Mensajes al mes, de 1 a 20,000"
                    idPrefix="channel"
                    type="number"
                    inputMode="numeric"
                    min={1}
                    max={MAX_CAP}
                    className="max-w-60"
                    value={cap}
                    onChange={(event) => onChange(event.target.value)}
                    error={error}
                />
            )}
            {limit !== null && limit > 0 && (
                <p className="text-sm tabular-nums">
                    {capCost(limit, page.whatsAppPrice)} Al llegar al tope, ese
                    mes ya no se manda por WhatsApp.
                </p>
            )}
            <p className="text-sm text-muted-foreground tabular-nums">
                Tu plan permite hasta {quota.toLocaleString('es-MX')} mensajes
                al mes. Este mes llevas {used.toLocaleString('es-MX')}.
            </p>
        </div>
    );
}
