import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/** The name of a QR screen, as RH tells it apart in the list («Entrada principal»). */
export default function ScreenNameField({
    defaultValue,
    error,
}: {
    defaultValue?: string;
    error: string | undefined;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor="screen-name">Nombre de la pantalla</Label>
            <Input
                id="screen-name"
                name="name"
                required
                maxLength={60}
                autoComplete="off"
                defaultValue={defaultValue}
                aria-invalid={error !== undefined}
                aria-describedby="screen-name-hint"
            />
            <p id="screen-name-hint" className="text-sm text-muted-foreground">
                Ejemplo: Entrada principal, Andén de carga.
            </p>
            <InputError message={error} />
        </div>
    );
}
