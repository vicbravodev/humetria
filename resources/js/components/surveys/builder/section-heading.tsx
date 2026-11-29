import CardControls from '@/components/surveys/builder/card-controls';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Section } from '@/lib/survey-definition';
import {
    moveSection,
    removeSection,
    updateSection,
} from '@/lib/surveys/builder';
import type { BuilderScope } from '@/types';

/** The title of a section, «Sección 2 de 3», with its buttons; one with no questions can be taken away. */
export default function SectionHeading({
    section,
    position,
    scope,
}: {
    section: Section;
    position: { index: number; total: number };
    scope: BuilderScope;
}) {
    const { apply, readOnly } = scope;
    const ordinal = position.index + 1;
    const removable = section.questions.length === 0;

    return (
        <div className="flex flex-wrap items-end justify-between gap-3">
            <div className="flex min-w-0 flex-[1_1_280px] flex-col gap-2">
                <Label
                    htmlFor={`${section.key}-title`}
                    className="text-caption text-muted-foreground uppercase"
                >
                    Sección {ordinal} de {position.total}
                </Label>
                <Input
                    id={`${section.key}-title`}
                    value={section.title}
                    disabled={readOnly}
                    maxLength={300}
                    className="text-lg font-semibold"
                    onChange={(event) =>
                        apply((d) =>
                            updateSection(d, section.key, {
                                title: event.target.value,
                            }),
                        )
                    }
                />
            </div>
            {!readOnly && (
                <CardControls
                    name={`la sección ${ordinal}`}
                    edges={{
                        first: position.index === 0,
                        last: position.index === position.total - 1,
                    }}
                    onMove={(step) =>
                        apply((d) => moveSection(d, section.key, step))
                    }
                    {...(removable
                        ? {
                              onRemove: () =>
                                  apply((d) => removeSection(d, section.key)),
                          }
                        : {})}
                />
            )}
        </div>
    );
}
