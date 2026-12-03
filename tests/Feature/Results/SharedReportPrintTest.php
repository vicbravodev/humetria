<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Responses\Models\AnonymousResponse;
use App\Modules\Responses\Models\TraumaScreening;
use App\Modules\Results\Models\ReportShare;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

mutates(App\Modules\Results\Http\Controllers\SharedReportController::class);

// The printed 7.7 report from a temporary link: the same document as in the panel, under the same rules as the shared screen
// (the token is the credential, the same expiry, revocation and blocked company, throttled, never indexed nor cached), and
// nothing of the Guía I. Each printing goes to the trail without anyone, as each opening does.

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-20 18:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme']);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->evaluation = Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $this->token = str_repeat('a', 64);
    $this->share = ReportShare::factory()->create(['campaign_id' => $this->evaluation->id, 'token_hash' => hash('sha256', $this->token), 'created_at' => now(), 'expires_at' => now()->addMinutes(15)]);
});

it('prints the report from the link with no account, records the printing and keeps it out of indexes and caches', function (): void {
    AnonymousResponse::factory()->count(5)->create(['campaign_id' => $this->evaluation->id, 'answers' => nom035Answers('nom035.guide-ii', 'never')]);
    TraumaScreening::factory()->create(['campaign_id' => $this->evaluation->id, 'requires_clinical_assessment' => true]);

    $response = $this->get(route('report.shared.print', $this->token))->assertOk()
        ->assertViewIs('results.report-print')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSeeInOrder(['Diagnóstico de factores de riesgo psicosocial', 'Acme · Planta Norte', 'Resumen ejecutivo', '4. Informe conforme al numeral 7.7', 'Impreso desde un enlace que Acme compartió; vence el 20 nov 2026, 12:15.'])
        ->assertDontSee('<dt>Por</dt>', false)
        ->assertDontSee('canaliz')
        ->assertDontSee('trauma');

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    expect(AuditEntry::query()->where('event', 'results.share_printed')->sole())
        ->tenant_id->toBe($this->tenant->id)
        ->actor_id->toBeNull()
        ->metadata->toEqual(['campaign_id' => $this->evaluation->id, 'share_id' => $this->share->id]);
});

it('prints nothing when the link expired, was revoked, is unknown or its company is blocked: the same page as the screen', function (Closure $break): void {
    $token = $this->token;
    $break($token, $this->tenant);

    $this->get(route('report.shared.print', $token))->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->component('results/shared-report')->where('report', null)->where('company', null));

    expect(AuditEntry::query()->where('event', 'results.share_printed')->exists())->toBeFalse();
})->with([
    'expired, to the second' => function (string &$token, Tenant $tenant): void {
        Carbon::setTestNow(now()->addMinutes(15));
    },
    'revoked' => function (string &$token, Tenant $tenant): void {
        DB::table('result_shares')->update(['revoked_at' => now()]);
    },
    'unknown' => function (string &$token, Tenant $tenant): void {
        $token = str_repeat('b', 64);
    },
    'blocked company' => function (string &$token, Tenant $tenant): void {
        $tenant->update(suspension());
    },
]);

it('is throttled per link like the shared screen', function (): void {
    expect(app('router')->getRoutes()->getByName('report.shared.print')->gatherMiddleware())->toContain('throttle:report-links');
});

it('keeps each chart with its heading, lets the 7.7 report follow the areas and moves the second annex whole', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get(route('tenant.campaigns.report.print', [$this->tenant, $this->evaluation->id]))
        ->assertSee('#dominios { break-inside: avoid; }', false)
        ->assertSee('#areas { break-inside: avoid; }', false)
        ->assertSee('<section id="informe">', false)
        ->assertSee('<div class="whole">', false);
});

it('gives the shared screen the address of its printed report', function (): void {
    $this->get(route('report.shared', $this->token))->assertInertia(fn (Assert $page) => $page->where('printUrl', route('report.shared.print', $this->token)));
});

it('prints the same report in the panel to whoever reads it, with who generated it', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get(route('tenant.campaigns.report.print', [$this->tenant, $this->evaluation->id]))->assertSee('<dt>Por</dt>', false);
});
