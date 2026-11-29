import ListEditor from '@/components/surveys/builder/list-editor';
import ScaleLabels from '@/components/surveys/builder/scale-labels';
import type { QuestionBodyProps } from '@/types';

/** A matrix: its statements, each answered with the same scale of 1 to 5. */
export default function MatrixBody({
    question,
    readOnly,
    change,
}: QuestionBodyProps) {
    if (question.type !== 'matrix') {
        return null;
    }

    return (
        <>
            <ListEditor
                legend="Afirmaciones, con la misma escala"
                items={question.rows}
                noun={{ one: 'Afirmación', the: 'la afirmación' }}
                mark={null}
                readOnly={readOnly}
                onRename={(index, text) =>
                    change((current) =>
                        current.type === 'matrix'
                            ? {
                                  ...current,
                                  rows: current.rows.map((row, at) =>
                                      at === index ? text : row,
                                  ),
                              }
                            : current,
                    )
                }
                onChange={(rows) =>
                    change((current) =>
                        current.type === 'matrix'
                            ? { ...current, rows }
                            : current,
                    )
                }
                addLabel="Agregar afirmación"
            />
            <ScaleLabels
                id={question.key}
                labels={question.scaleLabels}
                readOnly={readOnly}
                onChange={(scaleLabels) =>
                    change((current) =>
                        current.type === 'matrix'
                            ? { ...current, scaleLabels }
                            : current,
                    )
                }
            />
        </>
    );
}
