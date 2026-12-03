<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Attendance\Actions\ClearBadgePin;
use App\Modules\Attendance\Actions\IssueBadge;
use App\Modules\Attendance\Actions\RevokeBadge;
use App\Modules\Attendance\Exceptions\OwnRecordRefused;
use App\Modules\Attendance\Http\Controllers\BadgeController;
use App\Modules\Attendance\Listeners\AuditBadgeLock;
use App\Modules\Attendance\Support\QrImage;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Contracts\WorkerBadges;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Log;

mutates(IssueBadge::class, RevokeBadge::class, ClearBadgePin::class, BadgeController::class, AuditBadgeLock::class);

/*
 * The badge of a person without a phone (criterio 5.5): whoever manages attendance issues it, reissues it (the one before stops
 * at once), revokes it or clears its PIN so the person chooses another. The code is shown once, when issued, to be printed: never
 * again, never in the audit trail nor the logs. Never on one's own record (criterio 5.4).
 */
beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López']);
    memberOf($this->tenant, TenantRole::Owner);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

it('issues a badge and shows its code once, to be printed, with ids only in the audit trail and the logs', function (): void {
    Log::spy();
    $this->actingAs($this->hr)->from('/');

    $response = $this->post(route('tenant.attendance.people.badge.issue', ['acme', $this->ana->id]))->assertRedirect('/');

    $badge = WorkerBadge::query()->sole();
    $code = $response->baseResponse->getSession()?->get('inertia.flash_data.badge')['code'] ?? '';
    expect($code)->toMatch('/^[0-9A-Z]{12}$/')
        ->and(WorkerBadge::hashCode($code))->toBe($badge->code_hash)
        ->and($response->baseResponse->getSession()?->get('inertia.flash_data.badge'))->toBe(['code' => $code, 'name' => 'Ana López'])
        ->and(AuditEntry::query()->where('event', 'attendance.badge_issued')->sole()->metadata)->toEqual(['employee_id' => $this->ana->id, 'badge_id' => $badge->id])
        ->and(json_encode(AuditEntry::query()->pluck('metadata')))->not->toContain($code);
    Log::shouldNotHaveReceived('info', fn (string $event, array $context = []): bool => str_contains((string) json_encode($context), $code));
    Log::shouldHaveReceived('info')->with('attendance.badge_issued', ['employee_id' => $this->ana->id, 'badge_id' => $badge->id])->once();
});

it('flashes the QR of the plain code beside it, once, for the printed badge the tablet\'s camera reads', function (): void {
    $this->actingAs($this->hr);

    $response = $this->post(route('tenant.attendance.people.badge.issue', ['acme', $this->ana->id]));

    $code = $response->baseResponse->getSession()?->get('inertia.flash_data.badge')['code'] ?? '';
    expect($response->baseResponse->getSession()?->get('inertia.flash_data.badgeQr'))->toBe(QrImage::dataUri($code));
});

it('flashes no notice beside a badge just issued: its dialog already says it, and a notice would cover its title on a phone', function (): void {
    $this->actingAs($this->hr);

    $this->post(route('tenant.attendance.people.badge.issue', ['acme', $this->ana->id]))
        ->assertSessionHas('inertia.flash_data.badge')
        ->assertSessionMissing('inertia.flash_data.toast');
});

it('flashes no QR when no badge was issued', function (): void {
    $gone = EmployeeFactory::new()->deactivated()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $this->actingAs($this->hr);

    $this->post(route('tenant.attendance.people.badge.issue', ['acme', $gone->id]))->assertSessionMissing('inertia.flash_data.badgeQr');
});

it('reissues a badge: the one before stops at once, and the audit trail names both', function (): void {
    $old = WorkerBadge::factory()->withPin()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $this->actingAs($this->hr);

    $this->post(route('tenant.attendance.people.badge.issue', ['acme', $this->ana->id]))->assertSessionHas('inertia.flash_data.badge');

    $new = WorkerBadge::query()->whereNull('revoked_at')->sole();
    expect($old->refresh())->revoked_at->not->toBeNull()->revoked_reason->toBe('reissued')
        ->and(AuditEntry::query()->where('event', 'attendance.badge_reissued')->sole()->metadata)->toEqual(['employee_id' => $this->ana->id, 'badge_id' => $new->id, 'replaced_badge_id' => $old->id])
        ->and(AuditEntry::query()->where('event', 'attendance.badge_issued')->exists())->toBeFalse();
});

it('logs a reissue as such, with ids only', function (): void {
    WorkerBadge::factory()->withPin()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $this->actingAs($this->hr);
    Log::spy();

    $this->post(route('tenant.attendance.people.badge.issue', ['acme', $this->ana->id]));

    Log::shouldHaveReceived('info')->with('attendance.badge_reissued', ['employee_id' => $this->ana->id, 'badge_id' => WorkerBadge::query()->whereNull('revoked_at')->sole()->id])->once();
});

it('issues no badge to a person who left, and says so', function (): void {
    $gone = EmployeeFactory::new()->deactivated()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $this->actingAs($this->hr)->from('/');

    $this->post(route('tenant.attendance.people.badge.issue', ['acme', $gone->id]))
        ->assertRedirect('/')
        ->assertSessionMissing('inertia.flash_data.badge')
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => IssueBadge::GONE]);

    expect(WorkerBadge::query()->count())->toBe(0)->and(AuditEntry::query()->count())->toBe(0);
});

it('revokes a badge and clears a PIN, to the audit trail with ids, and says when there was no badge', function (): void {
    $badge = WorkerBadge::factory()->withPin()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'failed_attempts' => 3]);
    $this->actingAs($this->hr)->from('/');
    Log::spy();

    $this->delete(route('tenant.attendance.people.badge.pin', ['acme', $this->ana->id]))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Ana López elige un PIN nuevo la próxima vez que use su gafete.']);
    expect($badge->refresh())->pin_hash->toBeNull()->failed_attempts->toBe(0)->revoked_at->toBeNull()
        ->and(AuditEntry::query()->where('event', 'attendance.badge_pin_cleared')->sole()->metadata)->toEqual(['employee_id' => $this->ana->id, 'badge_id' => $badge->id]);

    $this->delete(route('tenant.attendance.people.badge.revoke', ['acme', $this->ana->id]))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'El gafete de Ana López ya no sirve.']);
    expect($badge->refresh())->revoked_reason->toBe('revoked_by_hr')
        ->and(AuditEntry::query()->where('event', 'attendance.badge_revoked')->sole()->metadata)->toEqual(['employee_id' => $this->ana->id, 'badge_id' => $badge->id]);

    $this->delete(route('tenant.attendance.people.badge.revoke', ['acme', $this->ana->id]))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => 'Ana López no tiene gafete.']);
    $this->delete(route('tenant.attendance.people.badge.pin', ['acme', $this->ana->id]))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => 'Ana López no tiene gafete.']);
    expect(AuditEntry::query()->count())->toBe(2);
    Log::shouldHaveReceived('info')->with('attendance.badge_pin_cleared', ['employee_id' => $this->ana->id, 'badge_id' => $badge->id])->once();
    Log::shouldHaveReceived('info')->with('attendance.badge_revoked', ['employee_id' => $this->ana->id, 'badge_id' => $badge->id])->once();
});

it('is only for whoever manages attendance, refused before anything is read', function (string $method, string $route): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

    $this->{$method}(route($route, ['acme', $this->ana->id]))->assertForbidden();
    expect(WorkerBadge::query()->count())->toBe(0);
})->with([
    'issue' => ['post', 'tenant.attendance.people.badge.issue'],
    'revoke' => ['delete', 'tenant.attendance.people.badge.revoke'],
    'clear the PIN' => ['delete', 'tenant.attendance.people.badge.pin'],
]);

it('finds nobody of another company', function (string $method, string $route): void {
    $this->actingAs($this->hr);
    $foreign = EmployeeFactory::new()->create();
    WorkerBadge::factory()->withPin()->create(['tenant_id' => $foreign->tenant_id, 'employee_id' => $foreign->id]);

    $this->{$method}(route($route, ['acme', $foreign->id]))->assertNotFound();
    expect(WorkerBadge::withoutGlobalScopes()->sole())->revoked_at->toBeNull()->pin_hash->not->toBeNull();
})->with([
    'issue' => ['post', 'tenant.attendance.people.badge.issue'],
    'revoke' => ['delete', 'tenant.attendance.people.badge.revoke'],
    'clear the PIN' => ['delete', 'tenant.attendance.people.badge.pin'],
]);

it('never issues, revokes nor clears one\'s own badge (criterio 5.4)', function (string $method, string $route): void {
    $mine = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'email' => $this->hr->email]);
    $badge = WorkerBadge::factory()->withPin()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $mine->id]);
    $this->actingAs($this->hr)->from('/');

    $this->{$method}(route($route, ['acme', $mine->id]))
        ->assertRedirect('/')
        ->assertSessionMissing('inertia.flash_data.badge')
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => OwnRecordRefused::MESSAGE]);

    expect(WorkerBadge::query()->sole())->id->toBe($badge->id)->revoked_at->toBeNull()->pin_hash->not->toBeNull()
        ->and(AuditEntry::query()->count())->toBe(0);
})->with([
    'issue' => ['post', 'tenant.attendance.people.badge.issue'],
    'revoke' => ['delete', 'tenant.attendance.people.badge.revoke'],
    'clear the PIN' => ['delete', 'tenant.attendance.people.badge.pin'],
]);

it('lets the owner alone handle their own badge, flagged in the audit trail', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'solo']);
    workIn($tenant);
    $owner = memberOf($tenant, TenantRole::Owner);
    $mine = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => WorkCenter::factory()->for($tenant)->create()->id, 'email' => $owner->email]);
    $this->actingAs($owner);

    $this->post(route('tenant.attendance.people.badge.issue', ['solo', $mine->id]))->assertSessionHas('inertia.flash_data.badge');

    expect(AuditEntry::query()->where('event', 'attendance.self_approved')->sole()->metadata)->toEqual(['action' => 'issue_badge', 'employee_id' => $mine->id]);
});

it('writes to the audit trail, with ids only, when a badge is locked by its fifth wrong PIN in a row', function (): void {
    $badge = WorkerBadge::factory()->withCode('K7M2Q9XR4T8P')->withPin('482913')->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    foreach (range(1, 4) as $try) {
        resolve(WorkerBadges::class)->verify('K7M2Q9XR4T8P', '000000');
    }
    expect(AuditEntry::query()->where('event', 'attendance.badge_locked')->exists())->toBeFalse();

    resolve(WorkerBadges::class)->verify('K7M2Q9XR4T8P', '000000');

    expect(AuditEntry::query()->where('event', 'attendance.badge_locked')->sole())
        ->tenant_id->toBe($this->tenant->id)->user_id->toBeNull()
        ->metadata->toEqual(['employee_id' => $this->ana->id, 'badge_id' => $badge->id]);
});
