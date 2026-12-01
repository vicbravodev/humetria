import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const MAX = 12;

/** The name under the icon, with how many of its 12 characters are used, and what goes there if it is left empty. */
export default function BrandShortNameField({
    current,
    fallback,
    error,
}: {
    current: string | null;
    fallback: string;
    error: string | undefined;
}) {
    const [name, setName] = useState(current ?? '');

    return (
        <div className="grid gap-2">
            <div className="flex items-baseline justify-between gap-3">
                <Label htmlFor="short-name">Nombre corto</Label>
                <span className="text-sm text-muted-foreground tabular-nums">
                    {name.length} de {MAX}
                </span>
            </div>
            <Input
                id="short-name"
                name="short_name"
                value={name}
                maxLength={MAX}
                onChange={(event) => setName(event.target.value)}
                aria-invalid={error !== undefined}
                aria-describedby="short-name-hint short-name-error"
            />
            <p id="short-name-hint" className="text-sm text-muted-foreground">
                Si lo dejas vacío usamos «{fallback}»: tu nombre comercial
                cortado a {MAX}.
            </p>
            <InputError id="short-name-error" message={error} />
        </div>
    );
}
