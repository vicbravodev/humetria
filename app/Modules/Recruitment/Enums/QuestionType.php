<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** How a question of the vacancy is answered. */
enum QuestionType: string
{
    case Text = 'text';
    case YesNo = 'yes_no';
    case Choice = 'choice';
    case File = 'file';
}
