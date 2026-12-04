import { Form } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { redeem } from '@/routes/attendance/device/kiosk';

const DIGITS = 6;

/** The six digits of a new screen, typed on the tablet; a wrong one is told the same whatever failed. */
export default function KioskCodeForm({
    slug,
    codeMinutes,
}: {
    /** The company's, for the address the code goes to. */
    slug: string;
    codeMinutes: number;
}) {
    const [code, setCode] = useState('');

    return (
        <Form
            {...redeem.form(slug)}
            onError={() => setCode('')}
            className="flex w-full max-w-md flex-col items-center gap-6 card p-6 text-center"
        >
            {({ errors, processing }) => (
                <>
                    <div className="flex flex-col gap-2">
                        <h1 className="text-title-portal">
                            Abrir la pantalla del QR
                        </h1>
                        <p className="text-pretty text-muted-foreground">
                            {`Escriba el código de seis números que le dieron en Recursos Humanos. Sirve una sola vez y vence a los ${codeMinutes} minutos.`}
                        </p>
                    </div>
                    <InputOTP
                        name="activation_code"
                        aria-label="Código de la pantalla"
                        maxLength={DIGITS}
                        value={code}
                        onChange={setCode}
                        pattern={REGEXP_ONLY_DIGITS}
                        inputMode="numeric"
                        autoComplete="off"
                        autoFocus
                        aria-invalid={errors['activation_code'] !== undefined}
                    >
                        {/* Under 360 px the boxes narrow to 32 px, so the six fit inside the card with their gap. */}
                        <InputOTPGroup>
                            {Array.from({ length: DIGITS }, (_, index) => (
                                <InputOTPSlot
                                    key={index}
                                    index={index}
                                    className="size-11 text-lg font-semibold tabular-nums max-[359px]:w-8 sm:size-14 sm:text-2xl"
                                />
                            ))}
                        </InputOTPGroup>
                    </InputOTP>
                    <InputError message={errors['activation_code']} />
                    <Button
                        type="submit"
                        size="lg"
                        className="w-full"
                        disabled={processing || code.length < DIGITS}
                    >
                        Abrir la pantalla
                    </Button>
                </>
            )}
        </Form>
    );
}
