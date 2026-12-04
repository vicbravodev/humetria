<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Actions\RegisterAppPhone;
use App\Modules\WorkerAccess\Enums\KeyKind;
use App\Modules\WorkerAccess\Enums\LinkKind;
use App\Modules\WorkerAccess\Enums\PhonePlatform;
use App\Modules\WorkerAccess\Exceptions\WorkerApiError;
use App\Modules\WorkerAccess\Models\WorkerAccessLink;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Notifications\AppPhoneRegistered;
use App\Modules\WorkerAccess\Support\NotMeLink;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

mutates(RegisterAppPhone::class, NotMeLink::class);

/* RH's invitation registers the phone of the app (criterio 5.1): one phone in use, and the person is told. */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 15:00:00', 'UTC'));
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana López', 'email' => 'ana@acme.mx']);
});

function invitationFor(object $test, array $attributes = []): WorkerAccessLink
{
    return WorkerAccessLink::factory()->create(['tenant_id' => $test->tenant->id, 'employee_id' => $test->ana->id, 'kind' => LinkKind::Issued, 'expires_at' => now()->addHours(48), ...$attributes]);
}

function registerPhone(WorkerAccessLink $link, ?string $id = null, string $key = 'SPKI-OF-THE-PHONE'): ?WorkerCredential
{
    return resolve(RegisterAppPhone::class)->handle($link, $id ?? (string) Str::uuid(), $key, PhonePlatform::Android, 'Pixel 9')?->key;
}

it('saves the phone as a key of the person, spends the invitation and tells the person, to the audit trail and the log', function (): void {
    Log::spy();
    $link = invitationFor($this);
    $id = (string) Str::uuid();

    $key = registerPhone($link, $id);

    expect($key?->refresh())->kind->toBe(KeyKind::Device)->platform->toBe(PhonePlatform::Android)->employee_id->toBe($this->ana->id)
        ->credential_id->toBe("device:{$id}")->public_key->toBe('SPKI-OF-THE-PHONE')->label->toBe('Pixel 9')->registered_via->toBe('issued_link')
        ->sign_count->toBe(0)->backup_eligible->toBeFalse()->revoked_at->toBeNull()
        ->and($link->refresh()->used_at)->not->toBeNull();
    $entry = AuditEntry::query()->where('event', 'worker_access.app_phone_registered')->sole();
    expect($entry)->subject_id->toBe($key->id)->and($entry->metadata)->toBe(['employee_id' => $this->ana->id, 'phones_replaced' => 0]);
    Log::shouldHaveReceived('info')->with('worker_access.app_phone_registered', ['key_id' => $key->id, 'employee_id' => $this->ana->id, 'phones_replaced' => 0])->once();
    Notification::assertSentOnDemand(AppPhoneRegistered::class, function (AppPhoneRegistered $notice, array $channels, object $to) use ($key): bool {
        $mail = $notice->toMail($to);

        return $to->routes['mail'] === 'ana@acme.mx' && $notice->mailBag() === MailBag::ESSENTIAL && $notice->tries === 3 && $notice->backoff() === [60, 300]
            && $mail->subject === 'Se registró un teléfono en su nombre' && $mail->greeting === 'Hola, Ana López'
            && $mail->introLines === ['Se registró el teléfono «Pixel 9» el 4 de diciembre de 2026 a las 9:00. Con él se entra a su portal en la app.', 'Si no fue usted, anúlelo ahora:']
            && $mail->actionText === 'No fui yo' && str_contains($mail->actionUrl, "/me/acme/not-me/{$key->id}")
            && $mail->outroLines === ['Al anularlo se cierran sus sesiones y avisamos a Recursos Humanos.'];
    });
});

it('leaves one phone in use: a new one revokes the one before, and the passkey stays', function (): void {
    $passkey = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $first = registerPhone(invitationFor($this));

    $second = registerPhone(invitationFor($this));

    expect($first?->refresh())->revoked_reason->toBe('replaced')->revoked_at->not->toBeNull()
        ->and($second?->refresh()->revoked_at)->toBeNull()
        ->and($passkey->refresh()->revoked_at)->toBeNull()
        ->and(AuditEntry::query()->where('event', 'worker_access.app_phone_registered')->where('subject_id', $second?->id)->sole()->metadata['phones_replaced'])->toBe(1);
});

it('changes nothing with an invitation that can no longer be spent', function (array $attributes): void {
    $old = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    expect(registerPhone(invitationFor($this, $attributes)))->toBeNull()
        ->and(WorkerCredential::query()->count())->toBe(1)
        ->and($old->refresh()->revoked_at)->toBeNull()
        ->and(AuditEntry::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'used' => [['used_at' => '2026-12-04 14:00:00']],
    'revoked' => [['revoked_at' => '2026-12-04 14:00:00']],
    'expired at this instant' => [['expires_at' => '2026-12-04 15:00:00']],
]);

it('never takes a link the person asked for: only RH\'s invitation registers a phone', function (): void {
    $link = invitationFor($this, ['kind' => LinkKind::Requested, 'issued_by' => null]);

    expect(fn () => registerPhone($link))->toThrow(InvalidArgumentException::class)
        ->and($link->refresh()->used_at)->toBeNull();
});

it('refuses an id of a phone already saved and leaves the invitation pending', function (): void {
    $id = (string) Str::uuid();
    registerPhone(invitationFor($this), $id);
    $link = invitationFor($this);

    expect(fn () => registerPhone($link, $id))->toThrow(fn (WorkerApiError $error) => expect($error)->errorCode->toBe('invalid_request')->status->toBe(422))
        ->and($link->refresh()->used_at)->toBeNull()
        ->and(WorkerCredential::query()->whereNull('revoked_at')->count())->toBe(1);
});

it('undoes everything when the audit trail cannot be written', function (): void {
    AuditEntry::creating(fn () => throw new RuntimeException('no audit'));
    $link = invitationFor($this);

    expect(fn () => registerPhone($link))->toThrow(RuntimeException::class, 'no audit')
        ->and($link->refresh()->used_at)->toBeNull()
        ->and(WorkerCredential::query()->count())->toBe(0);
});

it('registers without a notice for a person without email', function (): void {
    $this->ana->update(['email' => null]);

    expect(registerPhone(invitationFor($this)))->not->toBeNull();
    Notification::assertNothingSent();
});

it('never writes the key of the phone to the log or the audit trail', function (): void {
    $written = [];
    Log::listen(function (Illuminate\Log\Events\MessageLogged $log) use (&$written): void {
        $written[] = json_encode([$log->message, $log->context]);
    });

    registerPhone(invitationFor($this), key: 'THE-SECRET-LOOKING-KEY');

    expect(implode('', $written))->not->toContain('THE-SECRET-LOOKING-KEY')
        ->and(AuditEntry::query()->get()->toJson())->not->toContain('THE-SECRET-LOOKING-KEY');
});

it('never spends the invitation of another company', function (): void {
    $link = invitationFor($this);
    workIn(Tenant::factory()->create());

    expect(registerPhone($link))->toBeNull();
    workIn($this->tenant);
    expect($link->refresh()->used_at)->toBeNull()->and(WorkerCredential::query()->count())->toBe(0);
});
