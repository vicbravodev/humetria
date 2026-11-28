import InputError from '@/components/humetria/input-error';
import SettingsCareersIconField from '@/components/recruitment/settings-careers-icon-field';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { CareersField } from '@/lib/recruitment/careers';

/** One field of an item: a text, a longer text, its icon, or the consent of whoever a testimonial quotes. */
export default function SettingsCareersItemField({
    field,
    name,
    value,
    error,
}: {
    field: CareersField;
    name: string;
    value: string;
    error: string | undefined;
}) {
    const id = name.replaceAll(/[[\]]+/g, '-');

    if (field.kind === 'icon') {
        return (
            <SettingsCareersIconField name={name} value={value} error={error} />
        );
    }

    if (field.kind === 'consent') {
        return (
            <div className="grid gap-2">
                <div className="flex items-start gap-3">
                    <Checkbox
                        id={id}
                        name={name}
                        value="1"
                        defaultChecked={value === '1'}
                    />
                    <Label htmlFor={id} className="leading-snug">
                        Tengo su permiso por escrito para publicar su nombre y
                        sus palabras
                    </Label>
                </div>
                <p className="text-sm text-muted-foreground">
                    Sin permiso se guarda, pero no se publica. Si cambias lo que
                    dice o su nombre, vuelve a pedírselo.
                </p>
            </div>
        );
    }

    const Control = field.kind === 'textarea' ? Textarea : Input;

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>
                {field.label}
                {field.optional === true && (
                    <span className="font-normal text-muted-foreground">
                        {' '}
                        (opcional)
                    </span>
                )}
            </Label>
            <Control
                id={id}
                name={name}
                maxLength={field.max}
                defaultValue={value}
                aria-invalid={error !== undefined || undefined}
            />
            <InputError message={error} />
        </div>
    );
}
