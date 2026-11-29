<?php

declare(strict_types=1);

use App\Modules\Onboarding\Contracts\OnboardingStanding;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Support\EloquentOnboardingStanding;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Onboarding\OnboardingDocumentFactory;
use Database\Factories\Onboarding\OnboardingFileFactory;

mutates(EloquentOnboardingStanding::class);

beforeEach(function (): void {
    $this->a = Tenant::factory()->create();
    $this->b = Tenant::factory()->create();
});

it('counts nothing for a company without files', function (): void {
    workIn($this->a);

    expect(resolve(OnboardingStanding::class)->current())->toMatchObject(['open' => 0, 'withPendingDocuments' => 0, 'inReview' => 0]);
});

it('counts the open files, those still owing a required document and those with one to review, only of its company', function (): void {
    // Owes a required document.
    $owing = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id]);
    OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $owing->id]);
    OnboardingDocumentFactory::new()->accepted()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $owing->id]);
    // Owes one that was rejected, and has another to review.
    $both = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'status' => FileStatus::Review]);
    OnboardingDocumentFactory::new()->rejected()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $both->id]);
    OnboardingDocumentFactory::new()->uploaded()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $both->id]);
    // Only an optional document missing: owes nothing.
    $optional = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id]);
    OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $optional->id, 'required' => false]);
    // A complete file is not open, whatever it holds.
    $complete = OnboardingFileFactory::new()->complete()->createOne(['tenant_id' => $this->a->id]);
    OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $complete->id, 'required' => false]);
    // Another company's.
    $other = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->b->id, 'status' => FileStatus::Review]);
    OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->b->id, 'onboarding_file_id' => $other->id]);

    workIn($this->a);

    expect(resolve(OnboardingStanding::class)->current())->toMatchObject(['open' => 3, 'withPendingDocuments' => 2, 'inReview' => 1]);
});
