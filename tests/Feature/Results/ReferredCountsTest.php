<?php

declare(strict_types=1);

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Organization\Models\Employee;
use App\Modules\Responses\Models\TraumaScreening;
use App\Modules\Results\Contracts\EvaluationResults;
use App\Modules\Results\Enums\ReferralStatus;
use App\Modules\Results\Models\ScreeningReferral;
use App\Modules\Results\Support\CompanyEvaluationResults;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Str;

mutates(CompanyEvaluationResults::class);

/** A person of the evaluation whose Guía I requires a clinical assessment, channeled as given. */
function channeled(Campaign $campaign, ReferralStatus $status = ReferralStatus::Referred): TraumaScreening
{
    $screening = TraumaScreening::factory()->create(['campaign_id' => $campaign->id, 'requires_clinical_assessment' => true]);
    ScreeningReferral::factory()->create(['tenant_id' => $campaign->tenant_id, 'campaign_id' => $campaign->id, 'employee_id' => $screening->employee_id, 'status' => $status]);

    return $screening;
}

/** A person of the evaluation whose Guía I requires a clinical assessment, not channeled yet. */
function screenedForAssessment(Campaign $campaign): TraumaScreening
{
    return TraumaScreening::factory()->create(['campaign_id' => $campaign->id, 'requires_clinical_assessment' => true]);
}

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
});

// N35-2 (num. 5.5): who waits is a person who requires an assessment, still works for the company and has no record yet.
it('counts by evaluation the people who wait to be channeled, in a fixed number of reads', function (): void {
    $first = Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id]);
    $other = Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id]);
    $done = Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id]);
    screenedForAssessment($first);
    screenedForAssessment($first);
    channeled($first);
    channeled($first, ReferralStatus::Attended);
    screenedForAssessment($other);
    channeled($done);
    TraumaScreening::factory()->create(['campaign_id' => $first->id]);

    $this->expectsDatabaseQueryCount(3);

    expect(app(EvaluationResults::class)->waitingCounts([$first->id, $other->id, $done->id, (string) Str::uuid()]))->toBe([
        $first->id => 2,
        $other->id => 1,
    ]);
});

it('leaves out whoever no longer works for the company, channeled or not', function (): void {
    $campaign = Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id]);
    $gone = screenedForAssessment($campaign);
    $left = channeled($campaign);
    screenedForAssessment($campaign);
    Employee::query()->whereIn('id', [$gone->employee_id, $left->employee_id])->update(['deactivated_at' => now()]);

    expect(app(EvaluationResults::class)->waitingCounts([$campaign->id]))->toBe([$campaign->id => 1]);

    Employee::query()->whereKey($gone->employee_id)->update(['deactivated_at' => null]);

    expect(app(EvaluationResults::class)->waitingCounts([$campaign->id]))->toBe([$campaign->id => 2]);
});

it('reads nothing for no evaluation', function (): void {
    $this->expectsDatabaseQueryCount(0);

    expect(app(EvaluationResults::class)->waitingCounts([]))->toBe([]);
});

it('reads nothing of another company', function (): void {
    $campaign = Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id]);
    screenedForAssessment($campaign);
    workIn(Tenant::factory()->create());

    expect(app(EvaluationResults::class)->waitingCounts([$campaign->id]))->toBe([]);
});
