<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SaveNoticeTopics;
use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\Tenancy\Data\NoticeTopicSetting;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Actions\SaveNoticeMutes;
use App\Modules\WorkerAccess\Contracts\NoticeMutes;
use App\Modules\WorkerAccess\Models\NoticeMute;
use App\Modules\WorkerAccess\Support\EloquentNoticeMutes;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Log;

mutates(SaveNoticeMutes::class, EloquentNoticeMutes::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->createOne(['tenant_id' => $this->tenant->id]);
});

it('mutes nothing by default', function (): void {
    expect(resolve(NoticeMutes::class)->mutedTopics($this->ana->id))->toBe([])
        ->and(resolve(NoticeMutes::class)->counts())->toBe([]);
});

it('saves the muted topics and replaces them on the next save', function (): void {
    Log::spy();

    resolve(SaveNoticeMutes::class)->handle($this->ana->id, [NoticeTopic::Attendance, NoticeTopic::Leave]);

    expect(resolve(NoticeMutes::class)->mutedTopics($this->ana->id))->toEqualCanonicalizing([NoticeTopic::Attendance, NoticeTopic::Leave]);

    resolve(SaveNoticeMutes::class)->handle($this->ana->id, [NoticeTopic::Expenses]);

    expect(resolve(NoticeMutes::class)->mutedTopics($this->ana->id))->toBe([NoticeTopic::Expenses])
        ->and(NoticeMute::query()->count())->toBe(1);

    Log::shouldHaveReceived('info')->with('worker_access.notice_preferences_saved', ['muted' => 2])->once();
    Log::shouldHaveReceived('info')->with('worker_access.notice_preferences_saved', ['muted' => 1])->once();
});

it('ignores a topic the person may never mute', function (): void {
    resolve(SaveNoticeMutes::class)->handle($this->ana->id, [NoticeTopic::Approvals, NoticeTopic::SurveyInvitations, NoticeTopic::Leave]);

    expect(resolve(NoticeMutes::class)->mutedTopics($this->ana->id))->toBe([NoticeTopic::Leave]);
});

it('ignores a topic the company does not let the person mute', function (): void {
    resolve(SaveNoticeTopics::class)->handle($this->tenant->id, [new NoticeTopicSetting(NoticeTopic::Expenses, true, false)], null);

    resolve(SaveNoticeMutes::class)->handle($this->ana->id, [NoticeTopic::Expenses, NoticeTopic::SurveyResults]);

    expect(resolve(NoticeMutes::class)->mutedTopics($this->ana->id))->toBe([NoticeTopic::SurveyResults]);
});

it('clears every mute when the person saves none', function (): void {
    resolve(SaveNoticeMutes::class)->handle($this->ana->id, [NoticeTopic::Leave]);
    resolve(SaveNoticeMutes::class)->handle($this->ana->id, []);

    expect(resolve(NoticeMutes::class)->mutedTopics($this->ana->id))->toBe([])
        ->and(NoticeMute::query()->exists())->toBeFalse();
});

it('counts how many people muted each topic, never who', function (): void {
    $luis = EmployeeFactory::new()->createOne(['tenant_id' => $this->tenant->id]);
    $eva = EmployeeFactory::new()->createOne(['tenant_id' => $this->tenant->id]);

    resolve(SaveNoticeMutes::class)->handle($this->ana->id, [NoticeTopic::Attendance, NoticeTopic::Leave]);
    resolve(SaveNoticeMutes::class)->handle($luis->id, [NoticeTopic::Leave]);
    resolve(SaveNoticeMutes::class)->handle($eva->id, []);

    $counts = resolve(NoticeMutes::class)->counts();
    ksort($counts);

    expect($counts)->toBe(['attendance' => 1, 'leave' => 2]);
});

it('does not read nor change the mutes of another company', function (): void {
    $other = Tenant::factory()->create();
    $bruno = EmployeeFactory::new()->createOne(['tenant_id' => $other->id]);
    NoticeMute::factory()->create(['tenant_id' => $other->id, 'employee_id' => $bruno->id, 'topic' => NoticeTopic::Leave]);
    resolve(SaveNoticeMutes::class)->handle($this->ana->id, [NoticeTopic::Attendance]);

    expect(resolve(NoticeMutes::class)->mutedTopics($bruno->id))->toBe([])
        ->and(resolve(NoticeMutes::class)->counts())->toBe(['attendance' => 1])
        ->and(NoticeMute::query()->delete())->toBe(1);

    workIn($other);

    expect(resolve(NoticeMutes::class)->mutedTopics($bruno->id))->toBe([NoticeTopic::Leave])
        ->and(resolve(NoticeMutes::class)->mutedTopics($this->ana->id))->toBe([])
        ->and(resolve(NoticeMutes::class)->counts())->toBe(['leave' => 1]);
});

it('keeps one row per person and topic', function (): void {
    NoticeMute::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'topic' => NoticeTopic::Leave]);

    expect(fn () => NoticeMute::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'topic' => NoticeTopic::Leave]))
        ->toThrow(Illuminate\Database\UniqueConstraintViolationException::class);
});

it('drops the mutes with the person', function (): void {
    NoticeMute::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'topic' => NoticeTopic::Leave]);

    $this->ana->delete();

    expect(NoticeMute::query()->exists())->toBeFalse();
});

it('never ties a mute to a person of another company', function (): void {
    $bruno = EmployeeFactory::new()->createOne(['tenant_id' => Tenant::factory()->create()->id]);

    expect(fn () => NoticeMute::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $bruno->id, 'topic' => NoticeTopic::Leave]))
        ->toThrow(Illuminate\Database\QueryException::class);
});

it('stores only topics a person may mute', function (): void {
    expect(fn () => NoticeMute::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'topic' => NoticeTopic::Approvals]))
        ->toThrow(Illuminate\Database\QueryException::class);
});
