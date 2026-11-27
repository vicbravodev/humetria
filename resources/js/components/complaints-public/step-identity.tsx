import OptionCard from '@/components/humetria/option-card';
import NotifyEmailField from '@/components/complaints-public/notify-email-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Draft } from '@/lib/complaints/form';
import { NOTICE } from '@/lib/complaints/form';

/**
 * Step 4 of 4: how the person follows it up. Anonymous by default; with a name, only the handlers read it. The notice of an
 * event needs it. An address for the notices, optional, and then it is sent.
 */
export default function IdentityStep({
    draft,
    onChange,
}: {
    draft: Draft;
    onChange: (changes: Partial<Draft>) => void;
}) {
    const notice = draft.type === NOTICE;

    return (
        <fieldset className="flex flex-col gap-3">
            <legend className="mb-1 text-2xl font-semibold">
                ¿Cómo quiere darle seguimiento?
            </legend>
            <p className="text-base text-muted-foreground">
                En los dos casos le respondemos aquí mismo, con la referencia y
                la clave que le damos al enviarla.
            </p>
            {notice ? (
                <p className="rounded-lg bg-muted px-4 py-3 text-base">
                    Este aviso necesita su nombre: sin él no podemos canalizarle
                    a atención ni cuenta como el escrito que pide la norma. Solo
                    lo ven las personas que atienden el caso.
                </p>
            ) : (
                <OptionCard
                    name="identity_mode"
                    value="anonymous"
                    checked={draft.identityMode === 'anonymous'}
                    onChange={() => onChange({ identityMode: 'anonymous' })}
                    hint={
                        <span className="text-base">
                            No da su nombre. Le responderemos con su referencia
                            y su clave.
                        </span>
                    }
                    className="min-h-14"
                >
                    Anónima
                </OptionCard>
            )}
            <OptionCard
                name="identity_mode"
                value="confidential"
                checked={draft.identityMode === 'confidential'}
                onChange={() => onChange({ identityMode: 'confidential' })}
                hint={
                    <span className="text-base">
                        Da su nombre. Solo lo ven quienes atienden su queja,
                        nunca la persona de la que se trata.
                    </span>
                }
                className="min-h-14"
            >
                Confidencial
            </OptionCard>
            {draft.identityMode === 'confidential' && (
                <div className="grid gap-4 rounded-lg border bg-card p-4">
                    <div className="grid gap-2">
                        <Label htmlFor="reporter-name">Su nombre</Label>
                        <Input
                            id="reporter-name"
                            value={draft.reporterName}
                            maxLength={150}
                            autoComplete="off"
                            onChange={(event) =>
                                onChange({ reporterName: event.target.value })
                            }
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="reporter-contact">
                            Cómo contactarle (opcional)
                        </Label>
                        <Input
                            id="reporter-contact"
                            value={draft.reporterContact}
                            maxLength={200}
                            autoComplete="off"
                            onChange={(event) =>
                                onChange({
                                    reporterContact: event.target.value,
                                })
                            }
                        />
                    </div>
                </div>
            )}
            <div className="mt-2">
                <NotifyEmailField
                    value={draft.notifyEmail}
                    onChange={(notifyEmail) => onChange({ notifyEmail })}
                />
            </div>
        </fieldset>
    );
}
