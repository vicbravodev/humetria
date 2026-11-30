<?php

declare(strict_types=1);

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Organization\Models\Area;
use App\Modules\Responses\Contracts\ResponseReader;
use App\Modules\Responses\Data\AnonymousRecord;
use App\Modules\Responses\Data\ScreeningRecord;
use App\Modules\Responses\Models\AnonymousResponse;
use App\Modules\Responses\Models\TraumaScreening;
use App\Modules\Responses\Support\DatabaseResponseReader;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;

mutates(DatabaseResponseReader::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    $this->campaign = Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id]);
});

it('reads the anonymous answers of one guide of a campaign, with their area and nothing else', function (): void {
    $area = Area::factory()->create(['tenant_id' => $this->tenant->id]);
    $answers = nom035Answers('nom035.guide-ii', 'always', clients: false, supervises: false);
    AnonymousResponse::factory()->create(['campaign_id' => $this->campaign->id, 'area_id' => $area->id, 'answers' => $answers]);
    AnonymousResponse::factory()->create(['campaign_id' => $this->campaign->id, 'instrument' => 'nom035.guide-iii', 'answers' => nom035Answers('nom035.guide-iii')]);
    AnonymousResponse::factory()->create(['campaign_id' => Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id])->id]);
    workIn($this->tenant);

    expect(resolve(ResponseReader::class)->anonymous($this->campaign->id, 'nom035.guide-ii'))
        ->toEqual([new AnonymousRecord($area->id, 'dof-2018-10-23', $answers)]);
});

it('reads no anonymous answers of another company', function (): void {
    AnonymousResponse::factory()->create(['campaign_id' => $this->campaign->id]);
    workIn(Tenant::factory()->create());

    expect(resolve(ResponseReader::class)->anonymous($this->campaign->id, 'nom035.guide-ii'))->toBe([]);
});

it('counts the Guía I answered in a campaign and those that require a clinical assessment', function (): void {
    TraumaScreening::factory()->count(3)->create(['campaign_id' => $this->campaign->id]);
    TraumaScreening::factory()->count(2)->create(['campaign_id' => $this->campaign->id, 'requires_clinical_assessment' => true]);
    TraumaScreening::factory()->create(['requires_clinical_assessment' => true]);
    workIn($this->tenant);

    expect(resolve(ResponseReader::class)->screeningCounts($this->campaign->id))->toBe(['answered' => 5, 'requiring' => 2]);
});

it('names who requires a clinical assessment in several campaigns at once, leaving out those with nobody', function (): void {
    $other = Campaign::factory()->active()->create(['tenant_id' => $this->tenant->id]);
    $nobody = Campaign::factory()->active()->create(['tenant_id' => $this->tenant->id]);
    $requiring = TraumaScreening::factory()->count(2)->create(['campaign_id' => $this->campaign->id, 'requires_clinical_assessment' => true]);
    TraumaScreening::factory()->create(['campaign_id' => $this->campaign->id]);
    $alone = TraumaScreening::factory()->create(['campaign_id' => $other->id, 'requires_clinical_assessment' => true]);
    TraumaScreening::factory()->create(['campaign_id' => $nobody->id]);
    TraumaScreening::factory()->create(['requires_clinical_assessment' => true]);
    workIn($this->tenant);

    $people = resolve(ResponseReader::class)->requiringIds([$this->campaign->id, $other->id, $nobody->id]);

    expect($people)->toHaveCount(2)
        ->and($people[$this->campaign->id])->toEqualCanonicalizing($requiring->pluck('employee_id')->all())
        ->and($people[$other->id])->toBe([$alone->employee_id])
        ->and(resolve(ResponseReader::class)->requiringIds([]))->toBe([]);
});

it('pages who requires a clinical assessment, by when they answered', function (): void {
    TraumaScreening::factory()->create(['campaign_id' => $this->campaign->id, 'requires_clinical_assessment' => true, 'answered_at' => '2026-11-05 15:00:00']);
    $earlier = TraumaScreening::factory()->create(['campaign_id' => $this->campaign->id, 'requires_clinical_assessment' => true, 'answered_at' => '2026-11-03 15:00:00']);
    TraumaScreening::factory()->create(['campaign_id' => $this->campaign->id]);
    workIn($this->tenant);

    $page = resolve(ResponseReader::class)->requiringAssessment($this->campaign->id, perPage: 1, pageName: 'people');

    expect($page->total())->toBe(2)
        ->and($page->getPageName())->toBe('people')
        ->and($page->items())->toEqual([new ScreeningRecord($earlier->employee_id, CarbonImmutable::parse('2026-11-03 15:00:00'))]);
});

it('pages only who it is asked about, and leaves out who it is told to', function (): void {
    $first = TraumaScreening::factory()->create(['campaign_id' => $this->campaign->id, 'requires_clinical_assessment' => true, 'answered_at' => '2026-11-03 15:00:00']);
    $second = TraumaScreening::factory()->create(['campaign_id' => $this->campaign->id, 'requires_clinical_assessment' => true, 'answered_at' => '2026-11-05 15:00:00']);
    workIn($this->tenant);
    $reader = resolve(ResponseReader::class);
    $ids = fn ($page): array => array_map(fn (ScreeningRecord $record): string => $record->employeeId, $page->items());

    expect($ids($reader->requiringAssessment($this->campaign->id, except: [$first->employee_id])))->toBe([$second->employee_id])
        ->and($ids($reader->requiringAssessment($this->campaign->id, among: [$second->employee_id])))->toBe([$second->employee_id])
        ->and($ids($reader->requiringAssessment($this->campaign->id, among: [])))->toBe([])
        ->and($ids($reader->requiringAssessment($this->campaign->id)))->toBe([$first->employee_id, $second->employee_id]);
});

it('says whether one person of a campaign requires a clinical assessment', function (): void {
    $requiring = TraumaScreening::factory()->create(['campaign_id' => $this->campaign->id, 'requires_clinical_assessment' => true]);
    $not = TraumaScreening::factory()->create(['campaign_id' => $this->campaign->id]);
    $inOther = TraumaScreening::factory()->create(['requires_clinical_assessment' => true]);
    workIn($this->tenant);
    $reader = resolve(ResponseReader::class);

    expect($reader->requiresAssessment($this->campaign->id, $requiring->employee_id))->toBeTrue()
        ->and($reader->requiresAssessment($this->campaign->id, $not->employee_id))->toBeFalse()
        ->and($reader->requiresAssessment($this->campaign->id, $inOther->employee_id))->toBeFalse()
        ->and($reader->requiresAssessment($inOther->campaign_id, $inOther->employee_id))->toBeFalse();
});
