import InputError from '@/components/humetria/input-error';
import PageHeader from '@/components/humetria/page-header';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/**
 * The top of the scenario editor: its title in PageHeader (the saved name, or «Nuevo escenario»), that nothing is saved
 * until you say so, and the name in a field under it.
 */
export default function ScenarioNameField({
    caption,
    title,
    defaultValue,
    error,
}: {
    caption: string;
    title: string;
    defaultValue: string;
    error: string | undefined;
}) {
    return (
        <div className="grid gap-6">
            <PageHeader
                caption={caption}
                title={title}
                description="Mueve los valores y mira el costo al instante. Nada se guarda hasta que tú lo decidas."
            />
            <div className="grid max-w-[560px] gap-2">
                <Label htmlFor="scenario-name">Nombre del escenario</Label>
                <Input
                    id="scenario-name"
                    name="name"
                    maxLength={120}
                    defaultValue={defaultValue}
                    placeholder="Como Revisión 2027 · 6 %"
                    autoComplete="off"
                    aria-invalid={error === undefined ? undefined : true}
                    aria-describedby={
                        error === undefined ? undefined : 'scenario-name-error'
                    }
                />
                <InputError id="scenario-name-error" message={error} />
            </div>
        </div>
    );
}
