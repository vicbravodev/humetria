import OptionCard from '@/components/humetria/option-card';
import { TEMPLATE_HINTS } from '@/lib/permission-areas';
import type { RoleTemplateOption } from '@/types';

const BLANK = 'blank';

/**
 * «Empezar desde» of a role (board Roles 7c): «Desde cero» or a template of Humetría, as cards that are native radios.
 * Choosing one sets every area to what the template has; after that each area is adjusted on its own. On a role already
 * made (`editing`) nothing is chosen at first, and choosing says that nothing is saved yet.
 */
export default function RolePresets({
    templates,
    value,
    editing,
    onChoose,
}: {
    templates: RoleTemplateOption[];
    /** The template chosen, null for «Desde cero», undefined while none is (a role being edited). */
    value: string | null | undefined;
    editing: boolean;
    onChoose: (template: RoleTemplateOption | null) => void;
}) {
    const options = [
        {
            key: BLANK,
            label: 'Desde cero',
            hint: 'Sin ningún permiso',
            template: null,
        },
        ...templates.map((template) => ({
            key: template.key,
            label: template.label,
            hint: TEMPLATE_HINTS[template.key] ?? '',
            template,
        })),
    ];

    return (
        <fieldset className="flex min-w-0 flex-col gap-2">
            <legend className="mb-2 font-medium">Empezar desde</legend>
            <div className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:grid sm:grid-cols-[repeat(auto-fill,minmax(10rem,1fr))] sm:overflow-visible sm:px-0">
                {options.map((option) => (
                    <OptionCard
                        key={option.key}
                        test={`preset-${option.key}`}
                        name="preset"
                        value={option.key}
                        checked={
                            value !== undefined &&
                            (value ?? BLANK) === option.key
                        }
                        onChange={() => onChoose(option.template)}
                        hideInput
                        compact
                        className="w-44 shrink-0 flex-col items-stretch gap-0.5 sm:w-auto"
                    >
                        <span className="text-sm leading-5 font-semibold">
                            {option.label}
                        </span>
                        <span className="text-caption font-normal text-muted-foreground">
                            {option.hint}
                        </span>
                    </OptionCard>
                ))}
            </div>
            {editing && value !== undefined && (
                <p className="text-sm text-pretty text-muted-foreground">
                    Todavía no se guarda nada: elige «Guardar rol» para aplicar
                    estos niveles.
                </p>
            )}
        </fieldset>
    );
}
