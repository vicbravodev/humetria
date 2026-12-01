<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\WarnAccessEnding;
use App\Modules\Tenancy\Enums\TenantRestriction;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Notifications\AccessEnding;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

mutates(WarnAccessEnding::class, AccessEnding::class);

beforeEach(function (): void {
    Notification::fake();
    // 9:15 on 25 December in Mexico City.
    $this->travelTo('2026-12-25 15:15 UTC');
});

/** A company active until the end of the given day in Mexico City (midnight there, 06:00 UTC of the day after), with an owner. */
function endingCompany(string $lastDay, array $attributes = []): array
{
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'active_until' => Carbon\CarbonImmutable::parse($lastDay.' 00:00', 'America/Mexico_City')->addDay()->utc(), ...$attributes]);

    return [$tenant, memberOf($tenant, TenantRole::Owner)];
}

it('tells the owner and every superadmin seven days before the access ends, saying the last day', function (): void {
    $staff = superadmin();
    [$tenant, $owner] = endingCompany('2027-01-01');

    expect(resolve(WarnAccessEnding::class)->handle())->toBe(1);

    Notification::assertSentTo([$owner, $staff], AccessEnding::class, function (AccessEnding $notice) use ($owner): bool {
        $mail = $notice->toMail($owner);

        return $mail->subject === 'El acceso de Acme a Humetría termina el 1 de enero'
            && str_contains(implode("\n", $mail->introLines), 'Después de esa fecha el panel queda en solo lectura');
    });
});

it('tells again one day before, and never twice the same day before the same date', function (): void {
    superadmin();
    [, $owner] = endingCompany('2027-01-01');
    resolve(WarnAccessEnding::class)->handle();
    resolve(WarnAccessEnding::class)->handle();

    $this->travelTo('2026-12-27 15:15 UTC'); // five days before: nothing new
    resolve(WarnAccessEnding::class)->handle();
    Notification::assertSentToTimes($owner, AccessEnding::class, 1);

    $this->travelTo('2027-01-01 15:15 UTC'); // the last day
    resolve(WarnAccessEnding::class)->handle();
    resolve(WarnAccessEnding::class)->handle();
    Notification::assertSentToTimes($owner, AccessEnding::class, 2);
});

it('tells once, at the nearer mark, a company it finds already inside the last day', function (): void {
    [, $owner] = endingCompany('2026-12-25');

    resolve(WarnAccessEnding::class)->handle();
    resolve(WarnAccessEnding::class)->handle();

    Notification::assertSentToTimes($owner, AccessEnding::class, 1);
});

it('tells again when the date moved and the new one comes near', function (): void {
    [$tenant, $owner] = endingCompany('2027-01-01');
    resolve(WarnAccessEnding::class)->handle();

    $tenant->update(['active_until' => Carbon\CarbonImmutable::parse('2027-02-01 06:00 UTC')]);
    $this->travelTo('2027-01-25 15:15 UTC');
    resolve(WarnAccessEnding::class)->handle();

    Notification::assertSentToTimes($owner, AccessEnding::class, 2);
});

it('warns of the end of a trial the same way', function (): void {
    [, $owner] = endingCompany('2027-01-01', ['active_until' => null, 'trial_started_at' => now()->subDays(Tenant::TRIAL_DAYS - 3)]);

    resolve(WarnAccessEnding::class)->handle();

    Notification::assertSentTo($owner, AccessEnding::class, fn (AccessEnding $notice): bool => str_contains($notice->toMail($owner)->subject, 'La prueba de Acme en Humetría termina el'));
});

it('says nothing to a company far from its date, already past it, without dates, or stopped by a person', function (array $attributes): void {
    [, $owner] = endingCompany('2027-01-01', $attributes);

    expect(resolve(WarnAccessEnding::class)->handle())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'eight days away' => [['active_until' => '2027-01-03 06:00 UTC']],
    'already ended' => [['active_until' => '2026-12-25 06:00 UTC']],
    'no dates' => [['active_until' => null, 'trial_started_at' => null]],
    'read only' => [['restriction' => TenantRestriction::ReadOnly, 'restriction_reason' => 'Pago', 'restricted_at' => '2026-12-01']],
]);

it('logs each company it warned, and the owner it could not', function (): void {
    Log::spy();
    $tenant = Tenant::factory()->create(['active_until' => '2027-01-02 06:00 UTC']);

    resolve(WarnAccessEnding::class)->handle();

    Log::shouldHaveReceived('info')->with('tenant.access_ending_warned', ['tenant_id' => $tenant->id, 'days' => 7, 'ends_at' => '2027-01-02T06:00:00+00:00']);
    Log::shouldHaveReceived('warning')->with('tenant.owner_not_notified', ['tenant_id' => $tenant->id, 'event' => 'tenant.access_ending', 'why' => 'no_owner']);
});

it('queues the mail with three tries, after the commit', function (): void {
    $notice = new AccessEnding(App\Modules\Tenancy\Support\CompanyDirectory::summaryOf(Tenant::factory()->create()), '1 de enero', false);

    expect($notice->tries)->toBe(3)->and($notice->backoff())->toBe([60, 300])->and($notice->via(new AnonymousNotifiable))->toBe(['mail']);
});

it('runs from the tenancy:warn-access-ending command', function (): void {
    endingCompany('2027-01-01');

    $this->artisan('tenancy:warn-access-ending')->expectsOutputToContain('Avisos: 1')->assertSuccessful();
});
