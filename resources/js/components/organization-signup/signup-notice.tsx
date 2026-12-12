import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import { Checkbox } from '@/components/ui/checkbox';

/**
 * The privacy notice the person accepts before sending: the box, and the notice itself, opened in place from its link so the
 * form is not left.
 */
export default function SignupNotice({
    company,
    notice,
    error,
}: {
    company: string;
    notice: string;
    error?: string | undefined;
}) {
    const [open, setOpen] = useState(false);

    return (
        <div className="flex flex-col gap-3">
            <div className="flex items-start gap-3">
                <Checkbox
                    id="notice"
                    name="notice"
                    value="1"
                    aria-invalid={error !== undefined}
                    className="mt-0.5"
                />
                <label htmlFor="notice" className="text-base leading-6">
                    Leí el{' '}
                    <button
                        type="button"
                        aria-expanded={open}
                        aria-controls="notice-text"
                        onClick={() => setOpen((shown) => !shown)}
                        className="font-medium underline underline-offset-2"
                    >
                        aviso de privacidad
                    </button>{' '}
                    y acepto que {company} use estos datos para darme de alta.
                </label>
            </div>
            <InputError message={error} />
            {open && (
                <div
                    id="notice-text"
                    className="flex flex-col gap-3 rounded-xl bg-muted px-4 py-3.5 text-base text-muted-foreground"
                >
                    {notice.split('\n\n').map((paragraph) => (
                        <p key={paragraph}>{paragraph}</p>
                    ))}
                </div>
            )}
        </div>
    );
}
