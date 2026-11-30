<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Enums;

/** What a question of a custom survey asks for; info is a block of text that asks nothing. */
enum QuestionType: string
{
    case SingleChoice = 'single_choice';
    case MultipleChoice = 'multiple_choice';
    case Scale = 'scale';
    case Matrix = 'matrix';
    case Recommend = 'recommend';
    case ShortText = 'short_text';
    case LongText = 'long_text';
    case YesNo = 'yes_no';
    case Number = 'number';
    case Date = 'date';
    case Info = 'info';

    /** Number and date only in an identified survey: an exact age or date could point at a person in an anonymous one. */
    public function allowedIn(SurveyMode $mode): bool
    {
        return $mode === SurveyMode::Identified || ! in_array($this, [self::Number, self::Date], true);
    }
}
