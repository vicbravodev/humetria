import Notice from '@/components/humetria/notice';
import SaveError from '@/components/humetria/save-error';
import AddQuestionPanel from '@/components/surveys/builder/add-question-panel';
import BuilderHeader from '@/components/surveys/builder/builder-header';
import BuilderPreview from '@/components/surveys/builder/builder-preview';
import FieldErrors from '@/components/surveys/builder/field-errors';
import FieldsCard from '@/components/surveys/builder/fields-card';
import MainQuestionCard from '@/components/surveys/builder/main-question-card';
import SectionCard from '@/components/surveys/builder/section-card';
import { useSurveyBuilder } from '@/hooks/use-survey-builder';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { QuestionType } from '@/lib/survey-definition';
import { questionNumbers, ruleCandidates } from '@/lib/surveys/builder';
import { save } from '@/routes/tenant/surveys/builder';
import type { BuilderSurvey, BuilderVersion } from '@/types';

/**
 * The builder of one version: its fields, its sections with their rules and questions, what to add, and the preview
 * beside it. Nothing is saved until «Guardar»; a frozen version, or one of a survey the person only sees, is read.
 */
export default function BuilderEditor({
    survey,
    version,
    allowedTypes,
    canManage,
}: {
    survey: BuilderSurvey;
    version: BuilderVersion;
    allowedTypes: QuestionType[];
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const builder = useSurveyBuilder(
        version.definition,
        save.url([tenantSlug, survey.id, version.id]),
    );
    const readOnly = version.frozen || !canManage;
    const { definition } = builder;
    const scope = {
        apply: builder.apply,
        errors: builder.errors,
        dropped: builder.dropped,
        readOnly,
        identified: survey.mode === 'identified',
    };
    const numbers = questionNumbers(definition);
    const last = definition.sections.at(-1);

    return (
        <div className="flex flex-col gap-8">
            <BuilderHeader
                survey={survey}
                version={version}
                definition={definition}
                editing={{
                    editable: !readOnly,
                    canStartVersion:
                        version.frozen && version.latest && canManage,
                    changed: builder.changed,
                    saving: builder.saving,
                    onSave: builder.save,
                    onDiscard: builder.discard,
                }}
            />
            {version.frozen && (
                <Notice>
                    <strong>
                        Esta versión ya se lanzó y se lee, no se edita.
                    </strong>{' '}
                    {version.frozenOn === null
                        ? ''
                        : `Se congeló el ${version.frozenOn} con su primera aplicación. `}
                    Para cambiar algo, crea una versión nueva: las respuestas
                    que ya llegaron no se mueven.
                </Notice>
            )}
            {builder.failed && (
                <SaveError
                    onRetry={builder.retry}
                    processing={builder.saving}
                />
            )}
            <FieldErrors
                id="definition-errors"
                messages={builder.errors['definition']}
            />
            <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_420px] lg:items-start">
                <div className="flex min-w-0 flex-col gap-6">
                    <FieldsCard fields={definition.fields} scope={scope} />
                    <MainQuestionCard definition={definition} scope={scope} />
                    {definition.sections.map((section, index) => (
                        <SectionCard
                            key={section.key}
                            section={section}
                            position={{
                                index,
                                total: definition.sections.length,
                            }}
                            numbers={numbers}
                            scope={scope}
                            candidates={ruleCandidates(definition, section.key)}
                        />
                    ))}
                    {!readOnly && (
                        <AddQuestionPanel
                            lastSection={last?.title ?? null}
                            allowedTypes={allowedTypes}
                            apply={builder.apply}
                        />
                    )}
                </div>
                <aside className="flex flex-col gap-4 lg:sticky lg:top-24">
                    <BuilderPreview
                        definition={definition}
                        identified={survey.mode === 'identified'}
                    />
                </aside>
            </div>
        </div>
    );
}
