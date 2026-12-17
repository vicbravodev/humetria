import PortalField from '@/components/onboarding/portal-field';
import { Input } from '@/components/ui/input';

/** A text field of «Mi ingreso», big enough for a thumb: label, input and its error. */
export default function PortalTextField({
    id,
    label,
    value,
    error,
    numeric = false,
    capitals = false,
    maxLength,
    help,
    onChange,
}: {
    id: string;
    label: string;
    value: string;
    error?: string | undefined;
    numeric?: boolean;
    capitals?: boolean;
    maxLength?: number;
    /** A line under the field, such as where its value came from. */
    help?: string | undefined;
    onChange: (value: string) => void;
}) {
    return (
        <PortalField id={id} label={label} help={help} error={error}>
            <Input
                id={id}
                value={value}
                inputMode={numeric ? 'numeric' : undefined}
                autoCapitalize={capitals ? 'characters' : undefined}
                maxLength={maxLength}
                aria-invalid={error !== undefined}
                className="h-12 text-base"
                onChange={(event) => onChange(event.target.value)}
            />
        </PortalField>
    );
}
