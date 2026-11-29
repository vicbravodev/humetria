import { ShieldAlert } from 'lucide-react';
import InputError from '@/components/humetria/input-error';
import Notice from '@/components/humetria/notice';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

/**
 * Before saving permissions that open confidential data (spec: «advertencia en los sensibles»; board Roles 7c): exactly which
 * ones open, and the owner's confirmation, which the server asks for (`acknowledge_sensitive`). Nothing while none is added.
 */
export default function SensitiveConfirm({
    labels,
    copy,
    checked,
    onChange,
    error,
}: {
    labels: string[];
    /** «Este rol abre información sensible» and «Entiendo que quienes tengan este rol verán…». */
    copy: { title: string; consent: string };
    checked: boolean;
    onChange: (checked: boolean) => void;
    error: string | undefined;
}) {
    if (labels.length === 0) {
        return null;
    }

    return (
        <Notice
            icon={ShieldAlert}
            action={
                <div className="flex w-full flex-col gap-2.5">
                    <div className="flex items-start gap-2.5">
                        <Checkbox
                            id="acknowledge-sensitive"
                            checked={checked}
                            onCheckedChange={(value) =>
                                onChange(value === true)
                            }
                            aria-invalid={
                                error === undefined ? undefined : true
                            }
                            aria-describedby={
                                error === undefined
                                    ? undefined
                                    : 'acknowledge-sensitive-error'
                            }
                            className="mt-0.5 bg-card"
                        />
                        <Label
                            htmlFor="acknowledge-sensitive"
                            className="leading-5 font-normal"
                        >
                            {copy.consent}
                        </Label>
                    </div>
                    <InputError
                        id="acknowledge-sensitive-error"
                        message={error}
                    />
                </div>
            }
        >
            <strong>{copy.title}</strong> {labels.join(' · ')}
        </Notice>
    );
}
