<?php

declare(strict_types=1);

/*
| The knobs of Encuestas (custom surveys). The minimum people per group is not here: it is the company's (Tenancy's
| GroupMinimums), frozen in each application when it launches. The two minimums below can be raised from the environment but
| never lowered under their floor, because a lower one would let a few people be told apart in a comment or an index.
*/
return [
    /*
    | Comments a question needs before its comments are shown.
    */
    'min_comments' => max(10, (int) env('SURVEYS_MIN_COMMENTS', 10)),

    /*
    | Responses needed before the recommendation index (0–10) is shown.
    */
    'min_recommend' => max(30, (int) env('SURVEYS_MIN_RECOMMEND', 30)),

    /*
    | Seconds the tablet shows its thanks before it is ready for the next person.
    */
    'kiosk_reset_seconds' => 5,
];
