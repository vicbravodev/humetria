import { useState } from 'react';
import ChoiceField from '@/components/humetria/choice-field';
import Combobox from '@/components/humetria/combobox';
import VacancyExtraSteps from '@/components/recruitment/vacancy-extra-steps';
import VacancyField from '@/components/recruitment/vacancy-field';
import VacancySaveButtons from '@/components/recruitment/vacancy-save-buttons';
import VacancySection from '@/components/recruitment/vacancy-section';
import { Input } from '@/components/ui/input';
import { AUDIENCES } from '@/lib/recruitment/vacancies';
import type { VacancyEditing, VacancyEditorProps } from '@/types';

type Errors = Partial<Record<string, string>>;

/** «Publicación»: who sees the vacancy, its pipeline or its address, its own steps, the fixed statement and the buttons. */
export default function VacancyPublicationSection({
    vacancy,
    page,
    form,
}: {
    /** The vacancy being changed; null for a new one. */
    vacancy: VacancyEditing | null;
    page: Pick<
        VacancyEditorProps,
        'statement' | 'careersUrl' | 'templates' | 'analysis'
    >;
    form: { errors: Errors; processing: boolean };
}) {
    const [audience, setAudience] = useState(
        vacancy === null ? 'external' : vacancy.audience,
    );
    const errors = form.errors;

    return (
        <VacancySection id="vacancy-publication" title="Publicación">
            <ChoiceField
                name="audience"
                legend="¿Quién la puede ver?"
                columns={3}
                options={AUDIENCES}
                value={audience}
                onChange={setAudience}
                error={errors['audience']}
            />
            {vacancy === null ? (
                <VacancyField
                    id="pipeline_template_id"
                    label="Proceso"
                    hint="La vacante copia sus etapas; cambiarlo después en Ajustes no la toca."
                    error={errors['pipeline_template_id']}
                >
                    <Combobox
                        id="pipeline_template_id"
                        name="pipeline_template_id"
                        source={{ options: page.templates }}
                        defaultValue={page.templates[0]}
                        placeholder="Elige un proceso"
                    />
                </VacancyField>
            ) : (
                <VacancyField id="slug" label="Dirección pública">
                    <Input
                        id="slug"
                        readOnly
                        value={`${page.careersUrl}/${vacancy.slug}`}
                    />
                </VacancyField>
            )}
            <VacancyExtraSteps
                initial={vacancy === null ? [] : vacancy.extraSteps}
                errors={errors}
            />
            <div className="flex flex-col gap-1.5 rounded-[10px] bg-muted p-4">
                <p className="text-xs font-medium tracking-[0.025em] text-muted-foreground uppercase">
                    Sale en cada anuncio, no se edita
                </p>
                <p className="max-w-[620px]">{page.statement}</p>
            </div>
            <VacancySaveButtons
                status={vacancy === null ? null : vacancy.status}
                flagged={
                    page.analysis?.findings.filter(
                        (finding) =>
                            finding.phrase !== null && !finding.addressed,
                    ).length ?? 0
                }
                processing={form.processing}
                error={errors['vacancy']}
            />
        </VacancySection>
    );
}
