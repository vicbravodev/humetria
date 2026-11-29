<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Enums;

/** How long someone has worked in the company, in the coarse ranges a result may be cut by (never the exact date). */
enum TenureBand: string
{
    case UnderOne = 'lt1';
    case OneToThree = '1to3';
    case ThreeToSix = '3to6';
    case SixPlus = '6plus';
}
