import ListEditor from '@/components/surveys/builder/list-editor';
import { Button } from '@/components/ui/button';
import type { QuestionBodyProps } from '@/types';

/** The options of a question of one or several answers; «Otra» with text only in an identified survey. */
export default function ChoiceBody({
    question,
    readOnly,
    identified,
    change,
    renameOption,
}: QuestionBodyProps) {
    if (
        question.type !== 'single_choice' &&
        question.type !== 'multiple_choice'
    ) {
        return null;
    }
    const other = identified ? (
        <Button
            variant="ghost"
            size="sm"
            aria-pressed={question.allowOther}
            onClick={() =>
                change((current) =>
                    current.type === 'single_choice' ||
                    current.type === 'multiple_choice'
                        ? { ...current, allowOther: !current.allowOther }
                        : current,
                )
            }
        >
            {question.allowOther
                ? 'Quitar «Otra» con texto'
                : 'Agregar «Otra» con texto'}
        </Button>
    ) : (
        <span className="text-sm text-muted-foreground">
            «Otra» con texto: solo en encuestas identificadas.
        </span>
    );

    return (
        <>
            <ListEditor
                legend="Opciones"
                items={question.options}
                noun={{ one: 'Opción', the: 'la opción' }}
                mark={question.type === 'single_choice' ? 'round' : 'square'}
                readOnly={readOnly}
                onRename={renameOption}
                onChange={(options) =>
                    change((current) =>
                        current.type === 'single_choice' ||
                        current.type === 'multiple_choice'
                            ? { ...current, options }
                            : current,
                    )
                }
                addLabel="Agregar opción"
                footer={other}
            />
            {question.allowOther && (
                <p className="text-sm text-muted-foreground">
                    Al final va «Otra», con un texto que escribe la persona.
                </p>
            )}
        </>
    );
}
