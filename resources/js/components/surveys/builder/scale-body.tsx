import ScaleLabels from '@/components/surveys/builder/scale-labels';
import type { QuestionBodyProps } from '@/types';

/** A scale of 1 to 5: the labels of its two ends. */
export default function ScaleBody({
    question,
    readOnly,
    change,
}: QuestionBodyProps) {
    if (question.type !== 'scale') {
        return null;
    }

    return (
        <ScaleLabels
            id={question.key}
            labels={question.scaleLabels}
            readOnly={readOnly}
            onChange={(scaleLabels) =>
                change((current) =>
                    current.type === 'scale'
                        ? { ...current, scaleLabels }
                        : current,
                )
            }
        />
    );
}
