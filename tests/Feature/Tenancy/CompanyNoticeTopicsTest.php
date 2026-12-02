<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Tenancy\Actions\SaveNoticeTopics;
use App\Modules\Tenancy\Contracts\CompanyNoticeTopics;
use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\Tenancy\Data\NoticeTopicSetting;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantNoticeTopic;
use App\Modules\Tenancy\Support\EloquentCompanyNoticeTopics;
use Illuminate\Support\Facades\Log;

mutates(SaveNoticeTopics::class, EloquentCompanyNoticeTopics::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
});

it('turns every topic on by default', function (): void {
    $settings = resolve(CompanyNoticeTopics::class)->settings($this->tenant->id);

    expect(array_keys($settings))->toBe(array_map(fn (NoticeTopic $topic): string => $topic->value, NoticeTopic::cases()));

    foreach (NoticeTopic::cases() as $topic) {
        expect($settings[$topic->value])->toEqual(new NoticeTopicSetting($topic, true, $topic->personMayMute()));
    }
});

it('keeps what the owner saved', function (): void {
    resolve(SaveNoticeTopics::class)->handle($this->tenant->id, [
        new NoticeTopicSetting(NoticeTopic::Attendance, false, false),
        new NoticeTopicSetting(NoticeTopic::Documents, false, false),
    ], null);

    $settings = resolve(CompanyNoticeTopics::class)->settings($this->tenant->id);

    expect($settings['attendance'])->toEqual(new NoticeTopicSetting(NoticeTopic::Attendance, false, false))
        ->and($settings['documents'])->toEqual(new NoticeTopicSetting(NoticeTopic::Documents, false, false))
        ->and($settings['leave'])->toEqual(new NoticeTopicSetting(NoticeTopic::Leave, true, true));
});

it('never lets a person mute a topic that does not allow it', function (): void {
    resolve(SaveNoticeTopics::class)->handle($this->tenant->id, [new NoticeTopicSetting(NoticeTopic::Approvals, false, true)], null);

    $row = TenantNoticeTopic::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->sole();

    expect($row->topic)->toBe(NoticeTopic::Approvals)
        ->and($row->whatsapp_enabled)->toBeFalse()
        ->and($row->person_can_mute)->toBeFalse()
        ->and(resolve(CompanyNoticeTopics::class)->settings($this->tenant->id)['approvals']->personCanMute)->toBeFalse();
});

it('audits only the topics that changed', function (): void {
    Log::spy();

    resolve(SaveNoticeTopics::class)->handle($this->tenant->id, [
        new NoticeTopicSetting(NoticeTopic::Attendance, true, true), // as it already was
        new NoticeTopicSetting(NoticeTopic::Leave, false, true),
        new NoticeTopicSetting(NoticeTopic::Expenses, true, false),
    ], null);

    $entry = AuditEntry::query()->where('event', 'tenancy.notice_topics_saved')->sole();

    expect($entry->tenant_id)->toBe($this->tenant->id)
        ->and($entry->metadata)->toBe([
            'leave' => ['whatsapp' => false, 'person_can_mute' => true],
            'expenses' => ['whatsapp' => true, 'person_can_mute' => false],
        ])
        ->and(TenantNoticeTopic::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->count())->toBe(2);

    Log::shouldHaveReceived('info')->with('tenancy.notice_topics_saved', ['changed' => 2])->once();
});

it('leaves no audit entry when nothing changed', function (): void {
    resolve(SaveNoticeTopics::class)->handle($this->tenant->id, [new NoticeTopicSetting(NoticeTopic::Documents, true, false)], null);

    expect(AuditEntry::query()->where('event', 'tenancy.notice_topics_saved')->exists())->toBeFalse()
        ->and(TenantNoticeTopic::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('does not read another company', function (): void {
    $other = Tenant::factory()->create();

    resolve(SaveNoticeTopics::class)->handle($this->tenant->id, [new NoticeTopicSetting(NoticeTopic::Leave, false, false)], null);

    expect(resolve(CompanyNoticeTopics::class)->settings($other->id)['leave'])->toEqual(new NoticeTopicSetting(NoticeTopic::Leave, true, true));

    resolve(SaveNoticeTopics::class)->handle($other->id, [new NoticeTopicSetting(NoticeTopic::Leave, true, false)], null);

    expect(resolve(CompanyNoticeTopics::class)->settings($this->tenant->id)['leave'])->toEqual(new NoticeTopicSetting(NoticeTopic::Leave, false, false));

    workIn($other);

    expect(TenantNoticeTopic::query()->sole()->tenant_id)->toBe($other->id);
});

it('keeps one row per company and topic in the database', function (): void {
    TenantNoticeTopic::factory()->create(['tenant_id' => $this->tenant->id, 'topic' => NoticeTopic::Leave]);

    expect(fn () => TenantNoticeTopic::factory()->create(['tenant_id' => $this->tenant->id, 'topic' => NoticeTopic::Leave]))
        ->toThrow(Illuminate\Database\UniqueConstraintViolationException::class);
});
