import { useState } from 'react';
import ChoiceField from '@/components/humetria/choice-field';
import InputError from '@/components/humetria/input-error';
import SignupContact from '@/components/organization-signup/signup-contact';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { SignupErrors } from '@/hooks/use-signup-form';

type Gender = { value: string; label: string };

/** What the person writes about themselves: the keyword when the link asks one, name, contact, sex and job title. */
export default function SignupFields({
    asksKeyword,
    emailRequired,
    genders,
    errors,
}: {
    asksKeyword: boolean;
    emailRequired: boolean;
    genders: Gender[];
    errors: SignupErrors;
}) {
    const [gender, setGender] = useState<string | null>(null);

    return (
        <>
            {asksKeyword && (
                <div className="flex flex-col gap-2">
                    <Label htmlFor="keyword">Palabra clave</Label>
                    <Input
                        id="keyword"
                        name="keyword"
                        autoComplete="off"
                        autoCapitalize="characters"
                        required
                        aria-describedby="keyword-hint"
                        aria-invalid={errors.keyword !== undefined}
                        className="h-12 text-base"
                    />
                    <InputError message={errors.keyword} />
                    <p
                        id="keyword-hint"
                        className="text-base text-muted-foreground"
                    >
                        Viene en el cartel o se la da Recursos Humanos.
                    </p>
                </div>
            )}
            <div className="flex flex-col gap-2">
                <Label htmlFor="name">Nombre completo</Label>
                <Input
                    id="name"
                    name="name"
                    autoComplete="name"
                    required
                    aria-invalid={errors.name !== undefined}
                    className="h-12 text-base"
                />
                <InputError message={errors.name} />
            </div>
            <SignupContact emailRequired={emailRequired} errors={errors} />
            <ChoiceField
                name="gender"
                legend="Sexo"
                options={genders}
                value={gender}
                onChange={setGender}
                error={errors.gender}
                columns={3}
            />
            <div className="flex flex-col gap-2">
                <Label htmlFor="job_title" optional>
                    Puesto
                </Label>
                <Input
                    id="job_title"
                    name="job_title"
                    autoComplete="organization-title"
                    placeholder="Por ejemplo, operador de montacargas"
                    aria-invalid={errors.job_title !== undefined}
                    className="h-12 text-base"
                />
                <InputError message={errors.job_title} />
            </div>
        </>
    );
}
