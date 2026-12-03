import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { Delete } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { InputOTP, InputOTPGroup } from '@/components/ui/input-otp';

const DIGITS = 6;
const KEYS = ['1', '2', '3', '4', '5', '6', '7', '8', '9'];
const KEY = 'h-16 text-2xl font-semibold tabular-nums';

/**
 * A PIN of six numbers on a shared tablet (board «Sin teléfono»): six boxes that show a dot for each number, never the number,
 * and a keypad of its own, so the tablet's keyboard never covers the screen (a keyboard still types into it). It goes on by
 * itself at the sixth number; «Borrar» takes the last one back and «Cancelar» leaves. Nothing of it is kept: the field is a
 * password the browser does not offer to save, and it starts blank each time it appears.
 */
export default function PinPad({
    label,
    busy,
    onComplete,
    onCancel,
}: {
    /** What the PIN is for, said to a screen reader: «Su PIN», «Elija su PIN». */
    label: string;
    busy: boolean;
    onComplete: (pin: string) => void;
    onCancel: () => void;
}) {
    const [pin, setPin] = useState('');
    // What was typed so far, also between two taps faster than a render.
    const typed = useRef('');

    const type = (next: string) => {
        const digits = next.replace(/\D/g, '').slice(0, DIGITS);
        typed.current = digits;
        setPin(digits);

        if (digits.length === DIGITS) {
            onComplete(digits);
        }
    };

    return (
        <div className="flex w-full max-w-sm flex-col gap-5" data-pin-pad>
            <InputOTP
                maxLength={DIGITS}
                value={pin}
                onChange={type}
                pattern={REGEXP_ONLY_DIGITS}
                inputMode="none"
                type="password"
                autoComplete="off"
                autoFocus
                aria-label={label}
                disabled={busy}
                containerClassName="justify-center"
                render={({ slots }) => (
                    <InputOTPGroup aria-hidden className="gap-1.5 sm:gap-3">
                        {slots.map((slot, index) => (
                            <span
                                key={index}
                                // The box the next number goes in, by what was typed: a tap on a key leaves the field's
                                // own caret where it was, so its idea of the active box would stay on the first.
                                data-active={index === pin.length || undefined}
                                className="flex h-14 w-10 items-center justify-center rounded-md border border-input bg-card data-active:outline-2 data-active:outline-offset-2 data-active:outline-ring sm:w-12"
                            >
                                {slot.char !== null && (
                                    <span className="size-3 rounded-full bg-foreground" />
                                )}
                            </span>
                        ))}
                    </InputOTPGroup>
                )}
            />
            <p className="sr-only" role="status">
                {pin.length} de {DIGITS} números
            </p>
            <div className="grid grid-cols-3 gap-3">
                {KEYS.map((key) => (
                    <Button
                        key={key}
                        variant="outline"
                        className={KEY}
                        disabled={busy}
                        onClick={() => type(typed.current + key)}
                    >
                        {key}
                    </Button>
                ))}
                <Button
                    variant="outline"
                    className="h-16 text-lg"
                    disabled={busy || pin === ''}
                    onClick={() => type(typed.current.slice(0, -1))}
                >
                    <Delete aria-hidden />
                    Borrar
                </Button>
                <Button
                    variant="outline"
                    className={KEY}
                    disabled={busy}
                    onClick={() => type(`${typed.current}0`)}
                >
                    0
                </Button>
                <Button
                    variant="ghost"
                    className="h-16 text-lg"
                    onClick={onCancel}
                >
                    Cancelar
                </Button>
            </div>
        </div>
    );
}
