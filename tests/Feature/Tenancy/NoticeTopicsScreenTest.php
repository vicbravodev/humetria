<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Messaging\Models\Delivery;
use App\Modules\Messaging\Support\ChannelDeliveryTallies;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Http\Controllers\CompanyChannelsController;
use App\Modules\Tenancy\Http\Requests\UpdateNoticeTopicsRequest;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantNoticeTopic;
use App\Modules\WorkerAccess\Models\NoticeMute;
use Database\Factories\Tenancy\TenantChannelFactory;
use Inertia\Testing\AssertableInertia as Assert;

mutates(CompanyChannelsController::class, UpdateNoticeTopicsRequest::class, ChannelDeliveryTallies::class);

beforeEach(function (): void {
    config(['whatsapp.enabled' => true]);
    config(['billing.whatsapp.margin_percent' => 30, 'billing.whatsapp.costs' => [
        ['from' => '2026-07-01', 'currency' => 'MXN', 'unit_cost_micros' => 100_000, 'category' => 'UTILITY'],
        ['from' => '2026-07-01', 'currency' => 'MXN', 'unit_cost_micros' => 500_000, 'category' => 'MARKETING'],
    ]]);
    $this->travelTo('2026-12-01 18:00:00');
    [, $account] = paidCompany();
    $this->tenant = planFor($account, tenant: Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Autopartes del Bajío']));
    $this->owner = ownerOf($this->tenant);
});

/** One WhatsApp message Meta accepted for the company, `$daysAgo` before now. */
function acceptedMessage(Tenant $tenant, ?string $template, string $invitationType, mixed $acceptedAt = null, array $over = []): Delivery
{
    return Delivery::factory()->create(['tenant_id' => $tenant->id, 'template' => $template, 'invitation_type' => $invitationType, 'accepted_at' => $acceptedAt ?? now()->subDay(), ...$over]);
}

/** The form of «Avisos» with every topic on and mutable, unless `$over` (topic => values) says otherwise. */
function noticesForm(array $over = []): array
{
    return ['topics' => array_map(fn (NoticeTopic $topic): array => [
        'topic' => $topic->value,
        'whatsapp_enabled' => true,
        'person_can_mute' => $topic->personMayMute(),
        ...($over[$topic->value] ?? []),
    ], NoticeTopic::cases())];
}

/** @return array<string, mixed> the row of one topic in the page's props */
function topicRow(Assert $page, string $topic): array
{
    return collect($page->toArray()['props']['noticeTopics'])->firstWhere('topic', $topic);
}

it('shows every topic with what the company decided, whether the person may mute it and the muted count', function (): void {
    TenantNoticeTopic::query()->create(['tenant_id' => $this->tenant->id, 'topic' => 'leave', 'whatsapp_enabled' => false, 'person_can_mute' => false]);
    NoticeMute::factory()->count(2)->create(['tenant_id' => $this->tenant->id, 'topic' => NoticeTopic::Attendance]);
    NoticeMute::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'topic' => NoticeTopic::Attendance]);

    $this->actingAs($this->owner)->get(route('tenant.channels.edit', $this->tenant))->assertOk()->assertInertia(function (Assert $page): void {
        $page->component('tenancy/channels')->where('consentPaused', false)->has('noticeTopics', count(NoticeTopic::cases()));

        expect(array_column($page->toArray()['props']['noticeTopics'], 'topic'))->toBe(array_column(NoticeTopic::cases(), 'value'))
            ->and(topicRow($page, 'attendance'))->toBe(['topic' => 'attendance', 'label' => 'Asistencia', 'whatsAppEnabled' => true, 'personCanMute' => true, 'personMayMute' => true, 'monthlyCostMicros' => null, 'mutedCount' => 2])
            ->and(topicRow($page, 'leave'))->toBe(['topic' => 'leave', 'label' => 'Vacaciones', 'whatsAppEnabled' => false, 'personCanMute' => false, 'personMayMute' => true, 'monthlyCostMicros' => null, 'mutedCount' => 0])
            ->and(topicRow($page, 'approvals'))->toMatchArray(['personCanMute' => false, 'personMayMute' => false]);
    });
});

it('prices a topic by what Meta accepted in the last 30 days, each template at the rate of its category', function (): void {
    acceptedMessage($this->tenant, 'leave_decision_v1', 'worker_portal_notice');
    acceptedMessage($this->tenant, 'leave_decision_v1', 'worker_portal_notice');
    acceptedMessage($this->tenant, 'leave_decision_v1', 'worker_portal_notice', now()->subDays(30)->addMinute());
    // Meta took it as MARKETING: 0.65 MXN each.
    acceptedMessage($this->tenant, 'leave_days_granted_v1', 'worker_portal_notice');
    acceptedMessage($this->tenant, 'leave_days_granted_v1', 'worker_portal_notice');
    // Not counted: older than 30 days, not accepted, by mail, of another company.
    acceptedMessage($this->tenant, 'leave_decision_v1', 'worker_portal_notice', now()->subDays(30)->subMinute());
    acceptedMessage($this->tenant, 'leave_decision_v1', 'worker_portal_notice', over: ['accepted_at' => null]);
    acceptedMessage($this->tenant, null, 'worker_portal_notice', over: ['channel' => 'mail']);
    acceptedMessage(Tenant::factory()->create(), 'leave_decision_v1', 'worker_portal_notice');

    $this->actingAs($this->owner)->get(route('tenant.channels.edit', $this->tenant))->assertInertia(function (Assert $page): void {
        expect(topicRow($page, 'leave')['monthlyCostMicros'])->toBe(3 * 130_000 + 2 * 650_000)
            ->and(topicRow($page, 'attendance')['monthlyCostMicros'])->toBeNull();
    });
});

it('counts the deliveries of survey invitations and their reminders by their invitation type, at their category', function (): void {
    acceptedMessage($this->tenant, 'survey_invite_v1', 'campaign_participant');
    acceptedMessage($this->tenant, 'survey_reminder_v1', 'campaign_participant');
    acceptedMessage($this->tenant, 'trauma_invite_v1', 'campaign_participant');
    acceptedMessage($this->tenant, 'engagement_invite_v2', 'engagement_invitation');
    acceptedMessage($this->tenant, 'custom_survey_invite_anonymous_v1', 'survey_invitation_anonymous');
    acceptedMessage($this->tenant, 'custom_survey_reminder_identified_v1', 'survey_invitation_identified');
    // The portal invitation is no notice topic.
    acceptedMessage($this->tenant, 'worker_invite_v2', 'worker_access_link');

    $this->actingAs($this->owner)->get(route('tenant.channels.edit', $this->tenant))->assertInertia(function (Assert $page): void {
        expect(topicRow($page, 'survey_invitations')['monthlyCostMicros'])->toBe(5 * 130_000 + 650_000);
    });
});

it('gives HR no person: no names, no phones, only counts', function (): void {
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Rosalba Medina', 'mobile' => '+524421234567']);
    NoticeMute::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $employee->id, 'topic' => NoticeTopic::Leave]);

    $response = $this->actingAs($this->owner)->get(route('tenant.channels.edit', $this->tenant));

    $response->assertInertia(fn (Assert $page) => $page->where('noticeTopics.1.mutedCount', 1));
    expect(json_encode($response->viewData('page')['props']['noticeTopics']))->not->toContain('Rosalba')->not->toContain('4421234567')->not->toContain($employee->id);
});

it('says the notices are paused while WhatsApp waits for the owner to accept the new words', function (): void {
    TenantChannelFactory::new()->for($this->tenant)->whatsAppEnabled()->create(['consent_wording_version' => '2026-11-18']);

    $this->actingAs($this->owner)->get(route('tenant.channels.edit', $this->tenant))->assertInertia(fn (Assert $page) => $page->where('consentPaused', true));
});

it('tells the cost of a message and the one of the notices and invitations Meta charges as marketing', function (): void {
    $this->actingAs($this->owner)->get(route('tenant.channels.edit', $this->tenant))->assertInertia(fn (Assert $page) => $page
        ->where('costNotice', "WhatsApp tiene costo adicional: cada mensaje aceptado se cobra en tu estado de cuenta a \$0.13\u{A0}MXN más IVA; los avisos e invitaciones que Meta clasifica como marketing, a \$0.65\u{A0}MXN más IVA.")
        ->where('marketingPrice', ['micros' => 650_000, 'currency' => 'MXN']));
});

it('saves the topics, audits what changed and says so', function (): void {
    $this->actingAs($this->owner)->put(route('tenant.channels.notices.update', $this->tenant), noticesForm(['leave' => ['whatsapp_enabled' => false]]))
        ->assertSessionHasNoErrors()->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Guardamos los avisos.']);

    $row = TenantNoticeTopic::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->sole();
    expect($row->topic)->toBe(NoticeTopic::Leave)->and($row->whatsapp_enabled)->toBeFalse()->and($row->person_can_mute)->toBeTrue();
    $entry = AuditEntry::query()->where('event', 'tenancy.notice_topics_saved')->sole();
    expect($entry->actor_id)->toBe($this->owner->id)->and($entry->tenant_id)->toBe($this->tenant->id);
});

it('never lets a person mute a mandatory topic, whatever the form says', function (): void {
    $this->actingAs($this->owner)->put(route('tenant.channels.notices.update', $this->tenant), noticesForm(['documents' => ['person_can_mute' => true]]))->assertSessionHasNoErrors();

    expect(TenantNoticeTopic::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->exists())->toBeFalse();
});

it('refuses a form without every topic once', function (array $form, string $field): void {
    $this->actingAs($this->owner)->put(route('tenant.channels.notices.update', $this->tenant), $form)->assertSessionHasErrors($field);

    expect(TenantNoticeTopic::query()->withoutGlobalScopes()->count())->toBe(0);
})->with([
    'no topics' => [[], 'topics'],
    'one missing' => [['topics' => array_slice(noticesForm()['topics'], 1)], 'topics'],
    'one twice' => [['topics' => [...array_slice(noticesForm()['topics'], 1), noticesForm()['topics'][1]]], 'topics.9.topic'],
    'unknown topic' => [['topics' => [...array_slice(noticesForm()['topics'], 1), ['topic' => 'weather', 'whatsapp_enabled' => true, 'person_can_mute' => false]]], 'topics.9.topic'],
    'not a boolean' => [noticesForm(['leave' => ['whatsapp_enabled' => 'quizá']]), 'topics.1.whatsapp_enabled'],
    'missing a choice' => [['topics' => array_map(fn (array $row): array => ['topic' => $row['topic'], 'whatsapp_enabled' => true], noticesForm()['topics'])], 'topics.0.person_can_mute'],
]);

it('lets only the owner in: hr gets 403, another company 404', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->put(route('tenant.channels.notices.update', $this->tenant), noticesForm(['leave' => ['whatsapp_enabled' => false]]))->assertForbidden();
    $this->actingAs(ownerOf(Tenant::factory()->create()))->put(route('tenant.channels.notices.update', $this->tenant), noticesForm(['leave' => ['whatsapp_enabled' => false]]))->assertNotFound();

    expect(TenantNoticeTopic::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('answers 404 to the save while the staff works as the owner', function (): void {
    $this->actingAs(superadmin())->post(route('companies.impersonate', $this->tenant), supportEntry());

    $this->put(route('tenant.channels.notices.update', $this->tenant), noticesForm(['leave' => ['whatsapp_enabled' => false]]))->assertNotFound();

    expect(TenantNoticeTopic::query()->withoutGlobalScopes()->count())->toBe(0);
});
