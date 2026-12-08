<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Organization\Actions\DeactivateEmployee;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Actions\ReissueAccess;
use App\Modules\WorkerAccess\Jobs\SendWorkerInvitation;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use App\Modules\WorkerAccess\Support\NotMeLink;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\PersonalAccessToken;

/* What closes a person's access closes their phone's too, and RH sees the phone among their keys (contract §6). */
beforeEach(function (): void {
    // A quarter of a second into the second: the session and what closes it may fall in the same one.
    $this->travelTo(CarbonImmutable::parse('2026-12-04 15:00:00.250000', 'UTC'));
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Aceros del Norte', 'slug' => 'aceros']);
    $this->owner = ownerOf($this->tenant);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Mariana Ríos', 'email' => 'mariana@acme.mx', 'hired_on' => '2025-01-01']);
    $this->key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'label' => 'iPhone de Mariana']);
    $this->token = AppSessions::open($this->key)['token'];
});

function phoneHome(): TestResponse
{
    return test()->getJson('/api/worker/v1/companies/aceros/home', ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token]);
}

function disown(string $keyId): void
{
    $address = NotMeLink::for(resolve(Companies::class)->current(), $keyId);
    $confirm = '';
    test()->get($address)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$confirm): void {
        $confirm = $page->toArray()['props']['confirmUrl'];
    });
    test()->post($confirm)->assertRedirect();
}

function revokeAsOwner(string $keyId): void
{
    test()->actingAs(test()->owner)->post(route('tenant.worker-access.revoke', ['aceros', $keyId]))->assertRedirect();
}

function otherKeyOfAna(): string
{
    return WorkerCredential::factory()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id])->id;
}

it('ends the session of the phone, in the very second it opened, and stops the phone when it is the one closed', function (Closure $close, ?string $reason): void {
    phoneHome()->assertOk();
    $this->travel(100)->milliseconds();

    $close();

    phoneHome()->assertUnauthorized()->assertExactJson(['code' => 'session_expired']);
    workIn($this->tenant);
    expect($this->key->refresh()->revoked_reason)->toBe($reason)
        ->and(PersonalAccessToken::query()->count())->toBe(0);
})->with([
    'RH reissues the access' => [fn (): mixed => resolve(ReissueAccess::class)->handle(test()->ana->id, test()->owner->id), 'reissued'],
    '«No fui yo» on the phone' => [fn () => disown(test()->key->id), 'not_me'],
    '«No fui yo» on another key' => [fn () => disown(otherKeyOfAna()), null],
    'RH revokes the phone' => [fn () => revokeAsOwner(test()->key->id), 'revoked_by_hr'],
    'RH revokes another key' => [fn () => revokeAsOwner(otherKeyOfAna()), null],
    'the person leaves the company' => [fn (): mixed => resolve(DeactivateEmployee::class)->handle(test()->ana, effectiveOn: CarbonImmutable::parse('2026-12-01')), 'left_company'],
]);

it('shows RH the phone among the keys of the person, who counts as with a key, and never what verifies it', function (): void {
    $this->actingAs($this->owner)->get(route('tenant.worker-access.index', 'aceros'))->assertOk()->assertInertia(function (AssertableInertia $page): void {
        $page->where('counts.with_key', 1)
            ->where('people.data.0.status', 'with_key')
            ->where('people.data.0.keys.0.label', 'iPhone de Mariana')
            ->where('people.data.0.keys.0.synced', false);
        expect(json_encode($page->toArray()['props'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES))
            ->not->toContain($this->key->credential_id)->not->toContain(substr($this->key->public_key, 0, 40))
            ->not->toContain('credential_id')->not->toContain('public_key')->not->toContain('publicKey');
    });
});

it('does not invite again whoever only has the phone', function (): void {
    Queue::fake();

    $this->actingAs($this->owner)->post(route('tenant.worker-access.invite-center', 'aceros'), ['work_center_id' => $this->plant->id])->assertRedirect();

    Queue::assertNotPushed(SendWorkerInvitation::class);
    expect(AuditEntry::query()->where('event', 'worker_access.center_invited')->sole()->metadata)->toMatchArray(['sent' => 0, 'with_key' => 1]);
});
