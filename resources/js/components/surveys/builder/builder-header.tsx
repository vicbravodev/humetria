import { ClipboardList, Lock, User } from 'lucide-react';
import PageHeader from '@/components/humetria/page-header';
import BuilderActions from '@/components/surveys/builder/builder-actions';
import type { BuilderEditing } from '@/components/surveys/builder/builder-actions';
import { Badge } from '@/components/ui/badge';
import type { SurveyDefinition } from '@/lib/survey-definition';
import { builderStatus, sizeFact } from '@/lib/surveys/builder-text';
import type { BuilderSurvey, BuilderVersion } from '@/types';

/** The top of the builder: the version and its state, the survey's mode and size, and what can be done. */
export default function BuilderHeader({
    survey,
    version,
    definition,
    editing,
}: {
    survey: BuilderSurvey;
    version: BuilderVersion;
    definition: SurveyDefinition;
    editing: BuilderEditing;
}) {
    const anonymous = survey.mode === 'anonymous';
    const status = builderStatus(editing);

    return (
        <PageHeader
            caption={`Versión ${version.number} · ${version.frozen ? 'Congelada' : 'Borrador'}`}
            title={survey.name}
            status={
                status === null ? undefined : (
                    <Badge variant={status.variant}>{status.label}</Badge>
                )
            }
            facts={[
                {
                    icon: anonymous ? Lock : User,
                    text: `${anonymous ? 'Anónima' : 'Identificada'}: ${survey.modeLocked ? 'el modo ya no cambia' : 'se congela al lanzar'}`,
                },
                { icon: ClipboardList, text: sizeFact(definition) },
            ]}
        >
            <BuilderActions surveyId={survey.id} editing={editing} />
        </PageHeader>
    );
}
