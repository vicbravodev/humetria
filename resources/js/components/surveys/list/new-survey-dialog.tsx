import { useState } from 'react';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import PillChoice from '@/components/humetria/pill-choice';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { SurveyMode } from '@/lib/survey-definition';
import { store } from '@/routes/tenant/surveys';

const MODES: { value: SurveyMode; label: string }[] = [
    { value: 'anonymous', label: 'Anónima' },
    { value: 'identified', label: 'Identificada' },
];

/**
 * «Nueva encuesta»: its name and its mode, a blank version 1 to fill in the builder. The mode changes until the first
 * application launches.
 */
export default function NewSurveyDialog({
    open,
    onOpenChange,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();
    const [mode, setMode] = useState<SurveyMode>('anonymous');

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title="Nueva encuesta"
            description="Empieza en blanco: en el constructor agregas sus secciones y preguntas."
            form={store.form(tenantSlug)}
            submit="Crear encuesta"
        >
            {(errors) => (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor="survey-name">Nombre</Label>
                        <Input
                            id="survey-name"
                            name="name"
                            required
                            maxLength={120}
                            aria-invalid={
                                errors['name'] === undefined ? undefined : true
                            }
                            placeholder="Por ejemplo: Satisfacción de capacitación"
                        />
                        <InputError message={errors['name']} />
                    </div>
                    <div className="grid gap-2">
                        <PillChoice
                            name="mode"
                            legend="Modo"
                            options={MODES}
                            value={mode}
                            onChange={setMode}
                        />
                        <p className="text-sm text-muted-foreground">
                            {mode === 'anonymous'
                                ? 'Anónima: no se guarda quién contestó ni a qué hora.'
                                : 'Identificada: cada respuesta lleva el nombre de quien contestó.'}
                        </p>
                        <InputError message={errors['mode']} />
                    </div>
                </>
            )}
        </FormDialog>
    );
}
