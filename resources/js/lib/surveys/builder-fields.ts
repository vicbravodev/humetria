import { newKey } from '@/lib/survey-definition';
import type { SurveyDefinition } from '@/lib/survey-definition';
import { keysOf } from '@/lib/surveys/builder-keys';

/** The fields of the applications of a version: added with a key of their own, renamed and taken away by key. */
export function addField(definition: SurveyDefinition): SurveyDefinition {
    return {
        ...definition,
        fields: [
            ...definition.fields,
            {
                key: newKey('f', keysOf(definition)),
                label: '',
                required: false,
            },
        ],
    };
}

export function updateField(
    definition: SurveyDefinition,
    fieldKey: string,
    label: string,
): SurveyDefinition {
    return {
        ...definition,
        fields: definition.fields.map((field) =>
            field.key === fieldKey ? { ...field, label } : field,
        ),
    };
}

export function removeField(
    definition: SurveyDefinition,
    fieldKey: string,
): SurveyDefinition {
    return {
        ...definition,
        fields: definition.fields.filter((field) => field.key !== fieldKey),
    };
}

/** «Obligatorio»: whether each application must give the field a value. */
export function requireField(
    definition: SurveyDefinition,
    fieldKey: string,
    required: boolean,
): SurveyDefinition {
    return {
        ...definition,
        fields: definition.fields.map((field) =>
            field.key === fieldKey ? { ...field, required } : field,
        ),
    };
}
