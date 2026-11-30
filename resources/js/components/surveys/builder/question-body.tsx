import type { ComponentType } from 'react';
import ChoiceBody from '@/components/surveys/builder/choice-body';
import DateBody from '@/components/surveys/builder/date-body';
import InfoBody from '@/components/surveys/builder/info-body';
import MatrixBody from '@/components/surveys/builder/matrix-body';
import NumberBody from '@/components/surveys/builder/number-body';
import RecommendBody from '@/components/surveys/builder/recommend-body';
import ScaleBody from '@/components/surveys/builder/scale-body';
import TextBody from '@/components/surveys/builder/text-body';
import YesNoBody from '@/components/surveys/builder/yes-no-body';
import type { QuestionType } from '@/lib/survey-definition';
import type { QuestionBodyProps } from '@/types';

/** The editor of each type of question, by its type. */
const BODIES: Record<QuestionType, ComponentType<QuestionBodyProps>> = {
    single_choice: ChoiceBody,
    multiple_choice: ChoiceBody,
    scale: ScaleBody,
    matrix: MatrixBody,
    recommend: RecommendBody,
    short_text: TextBody,
    long_text: TextBody,
    yes_no: YesNoBody,
    number: NumberBody,
    date: DateBody,
    info: InfoBody,
};

/** What a card of the builder shows under the question, for its type. */
export default function QuestionBody(props: QuestionBodyProps) {
    const Body = BODIES[props.question.type];

    return <Body {...props} />;
}
