<?php

declare(strict_types=1);

use App\Modules\Billing\Models\UsageCounter;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\Participant;
use App\Modules\Messaging\Contracts\ChannelPicker;
use App\Modules\Messaging\Support\ChannelRules;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Tenancy\TenantChannelFactory;
use Database\Factories\Tenancy\TenantNoticeTopicFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

mutates(ChannelRules::class);

/*
 * A company that turned a notice topic off on WhatsApp writes that topic by mail, even with WhatsApp first.
 */

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-02 17:00:00');
    config(['whatsapp.enabled' => true, 'whatsapp.paused' => false, 'messaging.recipient_keys' => [1 => base64_encode('a-key')],
        'billing.versions.v2.plans.cumplimiento.quotas.whatsapp' => 100]);
});

function topicsCompany(?bool $invitationsOnWhatsApp, bool $demo = false): Tenant
{
    if ($demo) {
        $tenant = Tenant::factory()->demo()->create();
    } else {
        [, $account] = paidCompany();
        $tenant = planFor($account, tenant: Tenant::factory()->create());
    }

    TenantChannelFactory::new()->for($tenant)->whatsAppEnabled()->create(['preference' => $demo ? 2 : 1]);
    TenantChannelFactory::new()->for($tenant)->create(['channel' => 'mail', 'preference' => $demo ? 1 : 2]);

    if ($invitationsOnWhatsApp !== null) {
        TenantNoticeTopicFactory::new()->create(['tenant_id' => $tenant->id, 'topic' => NoticeTopic::SurveyInvitations, 'whatsapp_enabled' => $invitationsOnWhatsApp, 'person_can_mute' => false]);
    }

    return $tenant;
}

/** @return array<string, string> */
function routeTopic(Tenant $tenant, ?NoticeTopic $topic): array
{
    workIn($tenant);
    app()->forgetScopedInstances();

    return app(ChannelPicker::class)->route('a@example.com', '+528186875767', true, $topic);
}

it('writes a topic the company turned off on WhatsApp by mail', function (): void {
    expect(routeTopic(topicsCompany(false), NoticeTopic::SurveyInvitations))->toBe(['mail' => 'a@example.com']);
});

it('keeps WhatsApp for a topic the company left on', function (): void {
    expect(routeTopic(topicsCompany(true), NoticeTopic::SurveyInvitations))->toBe(['whatsapp' => '+528186875767'])
        ->and(routeTopic(topicsCompany(null), NoticeTopic::SurveyInvitations))->toBe(['whatsapp' => '+528186875767']);
});

it('keeps WhatsApp for other topics and without a topic', function (): void {
    $tenant = topicsCompany(false);

    expect(routeTopic($tenant, NoticeTopic::Attendance))->toBe(['whatsapp' => '+528186875767'])
        ->and(routeTopic($tenant, null))->toBe(['whatsapp' => '+528186875767']);
});

it('writes the demo by mail only for a topic it turned off on WhatsApp', function (): void {
    $tenant = topicsCompany(false, demo: true);

    expect(routeTopic($tenant, NoticeTopic::SurveyInvitations))->toBe(['mail' => 'a@example.com'])
        ->and(routeTopic($tenant, NoticeTopic::Attendance))->toBe(['mail' => 'a@example.com', 'whatsapp' => '+528186875767']);
});

it('invites a NOM-035 launch by mail and reserves no WhatsApp when the company turned invitations off there', function (): void {
    Notification::fake();
    $tenant = topicsCompany(false);
    $hr = memberOf($tenant, TenantRole::Hr);
    $plant = WorkCenter::factory()->for($tenant)->create();
    staffOf($tenant, $plant, 2)->values()->each(fn (Employee $employee, int $i) => $employee->update(['mobile' => '+52818687'.(5700 + $i), 'email' => "persona{$i}@example.test"]));

    $this->actingAs($hr)->post(route('tenant.campaigns.store', $tenant), ['work_center_id' => $plant->id]);
    $campaign = Campaign::query()->withoutGlobalScopes()->latest()->firstOrFail();
    $this->actingAs($hr)->post(route('tenant.campaigns.launch', [$tenant, $campaign->id]), ['closes_on' => '2026-11-20'])->assertSessionHasNoErrors();

    expect(Participant::query()->withoutGlobalScopes()->where('campaign_id', $campaign->id)->pluck('invited_via')->all())->toBe(['mail', 'mail'])
        ->and((int) UsageCounter::query()->where('tenant_id', $tenant->id)->where('meter', 'whatsapp')->sum('reserved'))->toBe(0);
});
