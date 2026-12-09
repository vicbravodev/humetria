<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\LunchRule;

mutates(LunchRule::class);

/* How much of the lunch agreed counts as worked (arts. 63 and 64, 2a./J. 84/2007, criterio 2.6). */
it('counts the half hour of a continuous day, all of a lunch that cannot leave the place and none of a discontinuous day', function (LunchRule $rule, int $lunch, int $counted): void {
    expect($rule->countedMinutes($lunch))->toBe($counted);
})->with([
    'continuous, an hour' => [LunchRule::Continuous, 60, 30],
    'continuous, exactly half an hour' => [LunchRule::Continuous, 30, 30],
    'continuous, less than half an hour' => [LunchRule::Continuous, 20, 20],
    'continuous, no lunch' => [LunchRule::Continuous, 0, 0],
    'cannot leave, an hour' => [LunchRule::OnSite, 60, 60],
    'discontinuous, two hours' => [LunchRule::Discontinuous, 120, 0],
]);
