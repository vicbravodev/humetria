<?php

declare(strict_types=1);

use App\Modules\Organization\Actions\SendSignupDigests;
use App\Modules\Organization\Enums\SignupMatch;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Organization\Notifications\SignupRequestsDigest;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

mutates(SendSignupDigests::class, SignupRequestsDigest::class);

// Once a day, whoever manages the organization gets one email when requests came by a link since the day before: how many
// came, by work center, and how many wait in all. Counts and centers only, never a person's name. Nothing when none came.

beforeEach(function (): void {
    Notification::fake();
    $this->travelTo('2026-12-12 14:45:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'aceros', 'trade_name' => 'Aceros del Norte']);
    $this->owner = ownerOf($this->tenant);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Apodaca']);
    $this->store = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Bodega Escobedo']);
    $this->plantLink = SignupLink::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $this->storeLink = SignupLink::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->store->id]);
});

/** @param  array<string, mixed>  $state */
function arrivedSignup(SignupLink $link, array $state = []): SignupRequest
{
    return SignupRequest::factory()->create(['tenant_id' => $link->tenant_id, 'signup_link_id' => $link->id, ...$state]);
}

function signupDigestTo(string $email): ?MailMessage
{
    $mail = null;
    Notification::assertSentOnDemand(SignupRequestsDigest::class, function (SignupRequestsDigest $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$mail): bool {
        if ($notifiable->routes['mail'] !== $email) {
            return false;
        }
        $mail = $notification->toMail($notifiable);

        return true;
    });

    return $mail;
}

it('tells whoever manages the organization how many requests came, by work center, and how many wait in all', function (): void {
    arrivedSignup($this->plantLink, ['name' => 'Rosa Aguilar', 'created_at' => now()->subHours(3)]);
    arrivedSignup($this->plantLink, ['created_at' => now()->subHours(20)]);
    arrivedSignup($this->storeLink, ['created_at' => now()->subHours(5)]);
    arrivedSignup($this->storeLink, ['created_at' => now()->subDays(3)]);
    Log::spy();

    $sent = resolve(SendSignupDigests::class)->handle();

    $mail = signupDigestTo($this->hr->email);
    expect($sent)->toBe(2)
        ->and($mail?->subject)->toBe('3 solicitudes de alta nuevas')
        ->and($mail?->introLines)->toBe([
            'Llegaron 3 solicitudes de alta por los enlaces de Aceros del Norte:',
            'Planta Apodaca: 2',
            'Bodega Escobedo: 1',
            'En total, 4 esperan tu revisión.',
        ])
        ->and($mail?->actionText)->toBe('Abrir el panel')
        ->and($mail?->actionUrl)->toBe(route('tenant.employees.signup-requests.index', 'aceros'))
        ->and((string) $mail?->render())->not->toContain('Rosa Aguilar')
        ->and(signupDigestTo($this->owner->email))->not->toBeNull();
    Log::shouldHaveReceived('info')->with('signup_request.digest_sent', ['count' => 2])->once();
});

it('speaks in the singular for one request', function (): void {
    arrivedSignup($this->plantLink, ['created_at' => now()->subHour()]);

    resolve(SendSignupDigests::class)->handle();

    expect(signupDigestTo($this->hr->email)?->subject)->toBe('1 solicitud de alta nueva')
        ->and(signupDigestTo($this->hr->email)?->introLines)->toBe([
            'Llegó 1 solicitud de alta por los enlaces de Aceros del Norte:',
            'Planta Apodaca: 1',
            'En total, 1 espera tu revisión.',
        ]);
});

it('names five work centers at most and counts the rest', function (): void {
    foreach (['Uno', 'Dos', 'Tres', 'Cuatro', 'Cinco', 'Seis', 'Siete'] as $index => $name) {
        $center = WorkCenter::factory()->for($this->tenant)->create(['name' => "Centro {$name}"]);
        $link = SignupLink::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id]);
        arrivedSignup($link, ['created_at' => now()->subMinutes(10 + $index)]);
        if ($index === 0) {
            arrivedSignup($link, ['created_at' => now()->subMinutes(5)]);
        }
    }

    resolve(SendSignupDigests::class)->handle();

    expect(signupDigestTo($this->hr->email)?->introLines)->toBe([
        'Llegaron 8 solicitudes de alta por los enlaces de Aceros del Norte:',
        'Centro Uno: 2',
        'Centro Cinco: 1',
        'Centro Cuatro: 1',
        'Centro Dos: 1',
        'Centro Seis: 1',
        'Y 2 centros más.',
        'En total, 8 esperan tu revisión.',
    ]);
});

it('sends nothing to whoever does not manage the organization', function (): void {
    $viewer = memberOf($this->tenant, TenantRole::Viewer);
    arrivedSignup($this->plantLink, ['created_at' => now()->subHour()]);

    resolve(SendSignupDigests::class)->handle();

    Notification::assertNotSentTo(new AnonymousNotifiable, SignupRequestsDigest::class, fn ($notification, $channels, $notifiable): bool => $notifiable->routes['mail'] === $viewer->email);
});

it('sends nothing when no request came since the day before, nor for one decided or sent twice', function (): void {
    arrivedSignup($this->plantLink, ['created_at' => now()->subHours(25)]);
    SignupRequest::factory()->approved()->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $this->plantLink->id, 'created_at' => now()->subHour()]);
    arrivedSignup($this->plantLink, ['created_at' => now()->subHour(), 'duplicate_match' => SignupMatch::Repeated]);

    expect(resolve(SendSignupDigests::class)->handle())->toBe(0);

    Notification::assertNothingSent();
});

it('sends a company its digest once a day, however many times it runs', function (): void {
    arrivedSignup($this->plantLink, ['created_at' => now()->subHour()]);

    resolve(SendSignupDigests::class)->handle();
    expect(resolve(SendSignupDigests::class)->handle())->toBe(0);

    Notification::assertSentOnDemandTimes(SignupRequestsDigest::class, 2);
});

it('leaves out a blocked company and the demo, and tells the others even when one of them fails', function (): void {
    Exceptions::fake();
    arrivedSignup($this->plantLink, ['created_at' => now()->subHour()]);
    $blocked = Tenant::factory()->suspended()->create();
    $demo = Tenant::factory()->demo()->create(['id' => '00000000-0000-4000-8000-000000000001', 'slug' => 'demo']);
    $broken = Tenant::factory()->create(['id' => '00000000-0000-4000-8000-000000000002', 'slug' => 'beta']);
    foreach ([$blocked, $demo, $broken] as $company) {
        ownerOf($company);
        $center = WorkCenter::factory()->for($company)->create();
        arrivedSignup(SignupLink::factory()->create(['tenant_id' => $company->id, 'work_center_id' => $center->id]), ['created_at' => now()->subHour()]);
    }
    $brokenCenter = WorkCenter::query()->withoutGlobalScopes()->where('tenant_id', $broken->id)->value('id');
    SignupRequest::retrieved(function (SignupRequest $request) use ($brokenCenter): void {
        if ($request->getAttribute('work_center_id') === $brokenCenter) {
            throw new RuntimeException('boom');
        }
    });

    resolve(SendSignupDigests::class)->handle();

    Exceptions::assertReported(fn (RuntimeException $failure): bool => $failure->getMessage() === 'boom');
    Notification::assertSentOnDemandTimes(SignupRequestsDigest::class, 2);
});
