import { validUntil } from '@/lib/organization/signup-links';

/** What a new link will be, beside its fields: how long it lasts, and how the people it brings in hear back. */
export default function SignupLinkFacts({
    days,
    invitesByWhatsApp,
}: {
    days: number;
    invitesByWhatsApp: boolean;
}) {
    return (
        <>
            <div className="flex flex-col gap-1 rounded-lg bg-muted p-4">
                <span className="text-caption caps text-muted-foreground">
                    Vigencia
                </span>
                <span className="font-medium">{validUntil(days)}</span>
                <span className="text-meta text-muted-foreground">
                    Cuando venza, lo renuevas desde la lista con un clic.
                </span>
            </div>
            <div className="flex flex-col gap-1 rounded-lg bg-muted p-4">
                <span className="text-caption caps text-muted-foreground">
                    Cómo les avisamos
                </span>
                <span className="font-medium">
                    {invitesByWhatsApp ? 'Por WhatsApp' : 'Por correo'}
                </span>
                <span className="text-meta text-muted-foreground">
                    {invitesByWhatsApp
                        ? 'Por eso el correo es opcional en el formulario.'
                        : 'Por eso el formulario les pide su correo.'}
                </span>
            </div>
        </>
    );
}
