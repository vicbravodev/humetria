<?php

declare(strict_types=1);

use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewInterviewer;
use App\Modules\Recruitment\Models\InterviewKit;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Models\Scorecard;
use App\Modules\Recruitment\Models\Vacancy;
use App\Support\DemoMail;
use Database\Seeders\Demo\DemoRoster;
use Database\Seeders\Demo\Stories\OnboardingStory;

/*
 * The recruitment and onboarding stories' groups: DemoStoriesTest includes this file inside its one test, on the prepared
 * demo, so `$this` is that test.
 */
return [
    'demo has open vacancies with a full pipeline and one onboarding in progress' => function (): void {
        // one vacancy open, one closed, and a requisition its hiring manager asked for, still waiting for RH
        $open = Vacancy::query()->where('status', VacancyStatus::Open)->sole();
        $closed = Vacancy::query()->where('status', VacancyStatus::Closed)->sole();
        $requisition = Requisition::query()->sole();

        expect(Vacancy::query()->count())->toBe(2)
            ->and($requisition->status)->toBe(RequisitionStatus::Pending)
            ->and(Vacancy::query()->where('requisition_id', $requisition->id)->exists())->toBeFalse();

        // the open one has someone in every stage, Contratado included; the one in the offer stage has an offer sent, and the
        // operator who went from temporary to permanent accepted hers on a signed letter and was hired without a new person
        $types = PipelineStage::query()->where('vacancy_id', $open->id)->pluck('type', 'id');
        $active = Application::query()->where('vacancy_id', $open->id)->where('disposition', Disposition::Active)->get();
        $hired = Application::query()->where('vacancy_id', $open->id)->where('disposition', Disposition::Hired)->sole();
        $offer = Offer::query()->where('status', OfferStatus::Sent)->sole();
        $accepted = Offer::query()->where('status', OfferStatus::Accepted)->sole();

        expect($active->push($hired)->map(fn (Application $application): string => $types[$application->pipeline_stage_id]->value)->unique()->sort()->values()->all())
            ->toEqualCanonicalizing(array_map(fn (StageType $type): string => $type->value, StageType::cases()))
            ->and($hired->employee_id)->toBe(DemoRoster::employeeId(OnboardingStory::NEWCOMER))
            ->and($accepted->application_id)->toBe($hired->id)
            ->and($accepted->signed_letter_file_id)->not->toBeNull()
            ->and(Employee::query()->count())->toBe(180)
            ->and($open->status)->toBe(VacancyStatus::Open)
            ->and($offer->status)->toBe(OfferStatus::Sent)
            ->and($offer->expires_at?->isFuture())->toBeTrue()
            ->and($types[$active->firstWhere('id', $offer->application_id)?->pipeline_stage_id])->toBe(StageType::Offer)
            // the closed one has nobody left in its process
            ->and(Application::query()->where('vacancy_id', $closed->id)->count())->toBeGreaterThan(0)
            ->and(Application::query()->where('vacancy_id', $closed->id)->where('disposition', Disposition::Active)->exists())->toBeFalse();

        // fictitious candidates whose mail never leaves, and no number a WhatsApp could reach
        foreach (Candidate::query()->get() as $candidate) {
            expect($candidate->email)->toEndWith('@'.DemoMail::DOMAIN)
                ->and($candidate->mobile)->toBeNull();
        }

        // one file in progress: the latest hire's, half done, its contract written and not yet acknowledged
        $file = OnboardingFile::query()->where('status', '!=', FileStatus::Complete)->sole();
        $documents = OnboardingDocument::query()->where('onboarding_file_id', $file->id)->get();
        $rejected = $documents->where('status', DocumentStatus::Rejected)->sole();
        $contract = EmploymentContract::query()->where('onboarding_file_id', $file->id)->sole();

        expect($file->employee_id)->toBe(DemoRoster::employeeId(OnboardingStory::NEWCOMER))
            ->and($documents->where('status', DocumentStatus::Accepted)->count())->toBeGreaterThan(0)
            ->and($documents->where('status', DocumentStatus::Pending)->count())->toBeGreaterThan(0)
            ->and($rejected->rejection_reason)->not->toBeNull()
            ->and($rejected->rejection_note)->not->toBeNull()
            ->and($contract->contract_type)->not->toBeNull()
            ->and($contract->salary_cents)->not->toBeNull()
            ->and($contract->acknowledged_at)->toBeNull();
    },
    'demo has an interview past with its kit and both scorecards sent' => function (): void {
        // one interview, already held, of a candidate who went past it to the assessment and is still in the process
        $interview = Interview::query()->sole();
        $application = Application::query()->findOrFail($interview->application_id);
        $stage = PipelineStage::query()->findOrFail($interview->pipeline_stage_id);
        $open = Vacancy::query()->where('status', VacancyStatus::Open)->sole();

        expect($interview->cancelled_at)->toBeNull()
            ->and($interview->ends_at->isPast())->toBeTrue()
            ->and($application->vacancy_id)->toBe($open->id)
            ->and($application->disposition)->toBe(Disposition::Active)
            ->and(PipelineStage::query()->findOrFail($application->pipeline_stage_id)->type)->toBe(StageType::Assessment)
            ->and($stage->type)->toBe(StageType::Interview);

        // its stage has a kit, every question tied to a criterion of the vacancy
        $kit = InterviewKit::query()->where('pipeline_stage_id', $stage->id)->sole();
        $questions = KitQuestion::query()->where('interview_kit_id', $kit->id)->pluck('job_criterion_id', 'id');
        $criteria = JobCriterion::query()->where('vacancy_id', $open->id)->pluck('id')->all();

        expect($questions->count())->toBeGreaterThanOrEqual(2)
            ->and($questions->every(fn (string $criterion): bool => in_array($criterion, $criteria, true)))->toBeTrue();

        // RH and the hiring manager, from their portal, each sent theirs, scoring every question of the kit from 1 to 4
        $panel = InterviewInterviewer::query()->where('interview_id', $interview->id)->pluck('interviewer_key')->all();
        $cards = Scorecard::query()->where('interview_id', $interview->id)->get();

        expect($panel)->toContain('employee:'.$open->hiring_manager_employee_id)
            ->and($cards->pluck('interviewer_key')->all())->toEqualCanonicalizing($panel)
            ->and($cards)->toHaveCount(2);

        foreach ($cards as $card) {
            expect($card->submitted_at)->not->toBeNull()
                ->and(array_keys($card->scores))->toEqualCanonicalizing($questions->keys()->all())
                ->and(collect($card->scores)->every(fn (int $score): bool => $score >= 1 && $score <= 4))->toBeTrue()
                ->and($card->notes)->not->toBeNull();
        }
    },
];
