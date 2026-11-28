import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import SettingRow from '@/components/humetria/setting-row';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/recruitment/settings';

/** A setting that is a number in a range (months, hours): its value as a badge and a dialog to change it. */
export default function SettingsNumberRow({
    icon,
    title,
    description,
    badge,
    field,
    label,
    value,
    min,
    max,
    canManage,
}: {
    icon: LucideIcon;
    title: string;
    description: string;
    badge: string;
    /** The column it changes, as the form sends it. */
    field: string;
    label: string;
    value: number;
    min: number;
    max: number;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);
    const id = `setting-${field}`;

    return (
        <SettingRow
            icon={icon}
            title={title}
            status={<Badge variant="secondary">{badge}</Badge>}
            description={description}
            action={
                canManage && (
                    <Button variant="outline" onClick={() => setOpen(true)}>
                        Cambiar
                    </Button>
                )
            }
        >
            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title={title}
                description={`Entre ${min} y ${max}.`}
                form={update.form(tenantSlug)}
                submit="Guardar"
            >
                {(errors) => (
                    <div className="grid gap-2">
                        <Label htmlFor={id}>{label}</Label>
                        <Input
                            id={id}
                            name={field}
                            type="number"
                            inputMode="numeric"
                            min={min}
                            max={max}
                            defaultValue={value}
                            className="max-w-40 tabular-nums"
                            aria-invalid={
                                errors[field] !== undefined || undefined
                            }
                        />
                        <InputError message={errors[field]} />
                    </div>
                )}
            </FormDialog>
        </SettingRow>
    );
}
