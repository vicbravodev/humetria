<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/**
 * The fixed kind of a stage of the pipeline, whatever the company calls it: the metrics read stages by their type. Every
 * pipeline has exactly one applied and one hired stage.
 */
enum StageType: string
{
    case Applied = 'applied';
    case Screening = 'screening';
    case Interview = 'interview';
    case Assessment = 'assessment';
    case Offer = 'offer';
    case Hired = 'hired';
}
