import { useState } from 'react';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import PillChoice from '@/components/humetria/pill-choice';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { hireDescription } from '@/lib/recruitment/hire';
import { store } from '@/routes/tenant/recruitment/hires';
import type { ProfileHire } from '@/types';

/**
 * «Contratar» for someone who joins the company: the area, prefilled from the vacancy, and the sex RH records (the IMSS
 * alta asks it too), so every tool of the company places the person from their first day. Their CURP confirms it later.
 */
export default function CandidateProfileHireDialog({
    open,
    onOpenChange,
    tenant,
    applicationId,
    name,
    hire,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    tenant: string;
    applicationId: string;
    name: string;
    hire: ProfileHire;
}) {
    const [gender, setGender] = useState<string | null>(null);

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={`¿Contratar a ${name}?`}
            description={hireDescription(false)}
            form={store.form({ tenant, application: applicationId })}
            submit="Contratar"
        >
            {(errors) => (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor="hire-area">Área</Label>
                        <Input
                            id="hire-area"
                            name="area"
                            maxLength={120}
                            defaultValue={hire.area ?? ''}
                            aria-invalid={
                                errors['area'] !== undefined || undefined
                            }
                        />
                        <InputError message={errors['area']} />
                    </div>
                    <div className="grid gap-1">
                        <PillChoice
                            name="gender"
                            legend="Sexo"
                            options={hire.genders}
                            value={gender}
                            onChange={setGender}
                        />
                        <p className="text-caption text-muted-foreground">
                            Lo pide el alta en el IMSS; su CURP lo confirma en
                            «Mi ingreso».
                        </p>
                        <InputError message={errors['gender']} />
                    </div>
                    <InputError message={errors['hire']} />
                </>
            )}
        </FormDialog>
    );
}
