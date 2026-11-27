<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Providers;

use App\Modules\Recruitment\Contracts\RecruitmentStanding;
use App\Modules\Recruitment\Support\EloquentRecruitmentStanding;
use Illuminate\Support\ServiceProvider;

/** Reclutamiento. Its contracts are bound here; routes, listeners and jobs arrive with the screens. */
final class RecruitmentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RecruitmentStanding::class, EloquentRecruitmentStanding::class);
    }
}
