import OptionBars from '@/components/surveys/results/option-bars';
import RecommendSplit from '@/components/surveys/results/recommend-split';
import ScaleRows from '@/components/surveys/results/scale-rows';
import { scaleRows } from '@/lib/surveys/results-chart';
import type { SurveyQuestionResult } from '@/types';

/** What a question shown says, drawn by its type: a scale or a matrix stacked, a recommendation split, choices in bars. */
export default function QuestionBody({
    result,
    recommendFloor,
}: {
    result: SurveyQuestionResult;
    recommendFloor: number;
}) {
    switch (result.type) {
        case 'scale':
        case 'matrix':
            return <ScaleRows rows={scaleRows(result)} />;
        case 'recommend':
            return <RecommendSplit result={result} floor={recommendFloor} />;
        case 'single_choice':
        case 'multiple_choice':
        case 'yes_no':
            return (
                <OptionBars
                    options={result.options ?? []}
                    multiple={result.type === 'multiple_choice'}
                />
            );
        default:
            return null;
    }
}
