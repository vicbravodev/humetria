<?php

declare(strict_types=1);

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Enums\LinkKind;
use App\Modules\WorkerAccess\Http\Controllers\Api\InvitationController;
use App\Modules\WorkerAccess\Http\Middleware\RequireAppVersion;
use App\Modules\WorkerAccess\Models\WorkerAccessLink;
use App\Modules\WorkerAccess\Support\AppChallenges;
use App\Modules\WorkerAccess\Support\AppCompany;
use App\Modules\WorkerAccess\Support\AppInvitations;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

mutates(InvitationController::class, RequireAppVersion::class, AppChallenges::class, AppInvitations::class, AppCompany::class);

/* The app shows the company of an invitation before it spends it (contract docs/api/registro-e-inicio.md §2.1). */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 15:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Aceros del Norte', 'slug' => 'aceros']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Mariana Ríos']);
});

function appInvitation(object $test, string $token = 'invitation-token', array $attributes = []): WorkerAccessLink
{
    workIn($test->tenant);

    return WorkerAccessLink::factory()->withToken($token)->create(['tenant_id' => $test->tenant->id, 'employee_id' => $test->ana->id, 'kind' => LinkKind::Issued, 'expires_at' => now()->addHours(48), ...$attributes]);
}

function preview(array $body = ['token' => 'invitation-token'], array $headers = ['X-App-Version' => '1.0.0']): TestResponse
{
    return test()->postJson('/api/worker/v1/invitations/preview', $body, $headers);
}

it('shows the company, the first name and the center of the person, and a challenge good for 5 minutes, without spending the invitation', function (): void {
    $plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Apodaca']);
    $this->ana->update(['work_center_id' => $plant->id]);
    $link = appInvitation($this);

    $response = preview()->assertOk();

    $response->assertExactJson([
        'company' => ['slug' => 'aceros', 'name' => 'Aceros del Norte', 'initials' => 'AN', 'logo' => null, 'logoDark' => null, 'colors' => null],
        'person' => ['firstName' => 'Mariana'],
        'center' => 'Planta Apodaca',
        'challenge' => $response->json('challenge'),
        'challengeExpiresAt' => '2026-12-04T15:05:00Z',
    ]);
    expect(strlen((string) base64_decode(strtr((string) $response->json('challenge'), '-_', '+/'), true)))->toBe(32)
        ->and($response->getContent())->not->toContain('Ríos')
        ->and($link->refresh()->used_at)->toBeNull();
});

it('names no center when the person has none in use', function (): void {
    $plant = WorkCenter::factory()->for($this->tenant)->archived()->create();
    $this->ana->update(['work_center_id' => $plant->id]);
    appInvitation($this);

    preview()->assertOk()->assertJsonPath('center', null)->assertJsonPath('person.firstName', 'Mariana');
});

it('hands each challenge once, within its time, only to who it was issued for', function (): void {
    $challenges = resolve(AppChallenges::class);
    $issued = $challenges->issue('register:a', 300);

    expect($challenges->take('register:b', $issued['challenge']))->toBeNull()
        ->and(strlen((string) $challenges->take('register:a', $issued['challenge'])))->toBe(32)
        ->and($challenges->take('register:a', $issued['challenge']))->toBeNull();

    $late = $challenges->issue('register:a', 300);
    $this->travel(301)->seconds();
    expect($challenges->take('register:a', $late['challenge']))->toBeNull();

    $soon = $challenges->issue('register:a', 300);
    workIn(Tenant::factory()->create());
    expect($challenges->take('register:a', $soon['challenge']))->toBeNull();
});

it('brings the logo with its size and the colors of the company, already readable', function (): void {
    Illuminate\Support\Facades\Storage::fake('public');
    $this->tenant->forceFill(['brand_color' => '#0b7a6f'])->save();
    appInvitation($this);
    $palette = App\Modules\Tenancy\Data\BrandPalette::from('#0b7a6f');

    preview()->assertOk()->assertJsonPath('company.colors', [
        'light' => ['primary' => $palette->light, 'onPrimary' => $palette->lightForeground, 'soft' => $palette->lightSoft],
        'dark' => ['primary' => $palette->dark, 'onPrimary' => $palette->darkForeground, 'soft' => $palette->darkSoft],
        'band' => ['color' => $palette->band, 'onColor' => $palette->onBand],
    ]);

    $logo = new App\Modules\Tenancy\Data\CompanyLogo('https://files.test/logo.png', 120, 32);
    $company = new App\Modules\Tenancy\Data\CompanySummary('id', 'Aceros', 'aceros', false, $logo, darkLogo: $logo);
    expect(AppCompany::of($company))->toMatchArray(['logo' => ['url' => 'https://files.test/logo.png', 'width' => 120, 'height' => 32], 'logoDark' => ['url' => 'https://files.test/logo.png', 'width' => 120, 'height' => 32]]);
});

it('answers the same 410 whatever makes the invitation unusable', function (Closure $spoil): void {
    appInvitation($this);
    $spoil($this);

    preview()->assertStatus(410)->assertExactJson(['code' => 'invitation_unusable']);
})->with([
    'used' => [fn () => WorkerAccessLink::query()->update(['used_at' => now()])],
    'expired' => [fn (object $test) => $test->travel(48)->hours()],
    'revoked' => [fn () => WorkerAccessLink::query()->update(['revoked_at' => now()])],
    'unknown' => [fn () => WorkerAccessLink::query()->delete()],
    'asked by the person' => [fn () => WorkerAccessLink::query()->update(['kind' => LinkKind::Requested, 'issued_by' => null])],
    'person who left' => [fn (object $test) => $test->ana->update(['deactivated_at' => now()])],
    'person without a name to greet' => [fn (object $test) => $test->ana->update(['name' => null, 'employee_number' => 'E-1'])],
    'blocked company' => [fn (object $test) => $test->tenant->forceFill(['restriction' => App\Modules\Tenancy\Enums\TenantRestriction::Suspended, 'restriction_reason' => 'Suspendida', 'restricted_at' => now()])->save()],
]);

it('asks the app to update when it sends no version, a malformed one or an old one', function (array $headers): void {
    config(['worker_access.app.min_version' => '1.2.0']);
    appInvitation($this);

    preview(headers: $headers)->assertStatus(426)->assertExactJson(['code' => 'upgrade_required']);
})->with([
    'none' => [[]],
    'malformed' => [['X-App-Version' => '1.2']],
    'with a suffix' => [['X-App-Version' => '1.2.0-beta']],
    'older' => [['X-App-Version' => '1.1.9']],
]);

it('lets the minimum version and a newer one in', function (string $version): void {
    config(['worker_access.app.min_version' => '1.2.0']);
    appInvitation($this);

    preview(headers: ['X-App-Version' => $version])->assertOk();
})->with(['1.2.0', '1.10.0']);

it('asks for version 1.0.0 at least out of the box', function (): void {
    expect(config('worker_access.app.min_version'))->toBe('1.0.0');
});

it('answers invalid_request to a body without the token', function (array $body): void {
    preview($body)->assertStatus(422)->assertExactJson(['code' => 'invalid_request']);
})->with([
    'nothing' => [[]],
    'not a string' => [['token' => ['a']]],
    'too long' => [['token' => str_repeat('a', 201)]],
]);

it('answers not_found as a code to an address of the API that does not exist', function (): void {
    $this->getJson('/api/worker/v1/nothing')->assertNotFound()->assertExactJson(['code' => 'not_found']);
});

it('stops the 11th try of one invitation in a minute, saying when to come back', function (): void {
    appInvitation($this);
    foreach (range(1, 10) as $try) {
        preview()->assertOk();
    }

    $response = preview()->assertStatus(429)->assertExactJson(['code' => 'too_many_requests']);
    expect((int) $response->headers->get('Retry-After'))->toBeGreaterThan(0);

    preview(['token' => 'another'])->assertStatus(410);
});

it('stops an address at the 31st try in a minute, whatever the invitation', function (): void {
    foreach (range(1, 30) as $try) {
        preview(['token' => (string) Str::uuid()])->assertStatus(410);
    }

    preview(['token' => (string) Str::uuid()])->assertStatus(429);
});

it('is never kept by anyone, and takes no cookie nor another site', function (array $body, int $status): void {
    appInvitation($this);

    $response = preview($body, ['X-App-Version' => '1.0.0', 'Origin' => 'https://evil.test'])->assertStatus($status);

    expect($response->headers->get('Cache-Control'))->toBe('no-store, private')
        ->and($response->headers->getCookies())->toBe([])
        ->and($response->headers->has('Access-Control-Allow-Origin'))->toBeFalse();
})->with([
    'answered' => [['token' => 'invitation-token'], 200],
    'refused' => [['token' => 'other'], 410],
    'invalid' => [[], 422],
]);

it('gives every request its id, in the answer and in its log lines, and never logs the token nor the challenge', function (): void {
    appInvitation($this);
    $lines = [];
    Log::listen(function (MessageLogged $log) use (&$lines): void {
        $lines[] = [$log->message, $log->context, Context::get('request_id')];
    });

    $response = preview()->assertOk();

    $line = collect($lines)->firstWhere(0, 'worker_access.invitation_previewed');
    expect($response->headers->get('X-Request-Id'))->toBeString()
        ->and($line[2] ?? null)->toBe($response->headers->get('X-Request-Id'))
        ->and(json_encode($lines))->not->toContain('invitation-token')->not->toContain((string) $response->json('challenge'));
});
