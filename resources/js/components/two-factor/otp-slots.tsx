import { InputOTPGroup, InputOTPSlot } from '@/components/ui/input-otp';
import { OTP_MAX_LENGTH } from '@/hooks/use-two-factor-auth';

export default function OtpSlots() {
    return (
        <InputOTPGroup>
            {Array.from({ length: OTP_MAX_LENGTH }, (_, index) => (
                // Under 360 px a box narrows to 40 px, so the six fit with their gap.
                <InputOTPSlot
                    key={index}
                    index={index}
                    className="size-11 max-[359px]:w-10"
                />
            ))}
        </InputOTPGroup>
    );
}
