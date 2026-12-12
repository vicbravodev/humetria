import InputError from '@/components/humetria/input-error';
import PhoneInput from '@/components/humetria/phone-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { SignupErrors } from '@/hooks/use-signup-form';

/**
 * How the invitation reaches the person: the mobile (WhatsApp) or the email. Either is enough where the company invites by
 * WhatsApp; where it cannot, the email is what the invitation needs.
 */
export default function SignupContact({
    emailRequired,
    errors,
}: {
    emailRequired: boolean;
    errors: SignupErrors;
}) {
    return (
        <>
            <div className="flex flex-col gap-2">
                <Label htmlFor="mobile" optional={emailRequired}>
                    Celular
                </Label>
                <PhoneInput
                    id="mobile"
                    name="mobile"
                    autoComplete="tel"
                    invalid={errors.mobile !== undefined}
                    describedBy={emailRequired ? undefined : 'mobile-hint'}
                    className="h-12"
                />
                <InputError message={errors.mobile} />
                {!emailRequired && (
                    <p
                        id="mobile-hint"
                        className="text-base text-muted-foreground"
                    >
                        Le enviaremos su invitación por WhatsApp. Si no tiene
                        celular, deje su correo.
                    </p>
                )}
            </div>
            <div className="flex flex-col gap-2">
                <Label htmlFor="email" optional={!emailRequired}>
                    Correo electrónico
                </Label>
                <Input
                    id="email"
                    name="email"
                    type="email"
                    autoComplete="email"
                    placeholder="nombre@correo.com"
                    required={emailRequired}
                    aria-invalid={errors.email !== undefined}
                    aria-describedby={emailRequired ? 'email-hint' : undefined}
                    className="h-12 text-base"
                />
                <InputError message={errors.email} />
                {emailRequired && (
                    <p
                        id="email-hint"
                        className="text-base text-muted-foreground"
                    >
                        Por ahí le llegará su invitación.
                    </p>
                )}
            </div>
        </>
    );
}
