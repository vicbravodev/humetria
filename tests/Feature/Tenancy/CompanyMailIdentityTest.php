<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Tenancy\Actions\ConfirmReplyTo;
use App\Modules\Tenancy\Actions\SendReplyToConfirmation;
use App\Modules\Tenancy\Actions\SetCompanyMailIdentity;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Http\Controllers\ReplyToController;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Notifications\ConfirmReplyToEmail;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;

mutates(SetCompanyMailIdentity::class, SendReplyToConfirmation::class, ConfirmReplyTo::class, ReplyToController::class, ConfirmReplyToEmail::class);

/*
 * «Correo» in «Configuración › Marca» (M3): the name the company's emails go out in, and the address its people's replies
 * reach, used only once someone opened the link sent to it (an owner could type an address that is not theirs).
 */

beforeEach(function (): void {
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Grupo Altamar']);
    $this->owner = ownerOf($this->tenant);
});

/** @param  array<string, mixed>  $fields */
function saveMail(Tenant $tenant, array $fields): Illuminate\Testing\TestResponse
{
    return test()->put(route('tenant.brand.mail.update', $tenant), $fields + ['sender_name' => '', 'reply_to' => '']);
}

/** The link the confirmation email carries. */
function confirmationLink(): string
{
    $link = '';
    Notification::assertSentOnDemand(ConfirmReplyToEmail::class, function (ConfirmReplyToEmail $notification, array $channels, AnonymousNotifiable $notifiable) use (&$link): bool {
        $link = $notification->link;

        return true;
    });

    return $link;
}

it('shows the owner the trade name as sender and no address for replies', function (): void {
    $this->actingAs($this->owner)
        ->get(route('tenant.brand.edit', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('senderName', null)
            ->where('replyTo', null)
            ->where('replyToConfirmed', false));
});

it('keeps the sender name, and the address for replies pending until its link is opened', function (): void {
    Log::spy();

    $this->actingAs($this->owner);
    saveMail($this->tenant, ['sender_name' => 'RH Grupo Altamar', 'reply_to' => 'RH@GrupoAltamar.mx'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('tenant.brand.edit', $this->tenant))
        ->assertSessionHas(SessionKey::FLASH_DATA, ['toast' => ['type' => 'success', 'message' => 'Correo guardado. Te mandamos un enlace para confirmar la dirección de respuesta.']]);

    $tenant = $this->tenant->refresh();

    expect($tenant->mail_sender_name)->toBe('RH Grupo Altamar')
        ->and($tenant->reply_to)->toBe('rh@grupoaltamar.mx')
        ->and($tenant->reply_to_confirmed_at)->toBeNull();
    Notification::assertSentOnDemand(ConfirmReplyToEmail::class, fn (ConfirmReplyToEmail $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'rh@grupoaltamar.mx');
    // What changed, never the address: it is a person's.
    Log::shouldHaveReceived('info')->with('tenant.reply_to_requested', ['tenant_id' => $this->tenant->id]);
    expect(AuditEntry::query()->where('event', 'tenant.reply_to_requested')->sole()->metadata)->toBe([])
        ->and(AuditEntry::query()->where('event', 'tenant.mail_sender_updated')->sole()->metadata)->toBe([]);

    $this->get(route('tenant.brand.edit', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('senderName', 'RH Grupo Altamar')
            ->where('replyTo', 'rh@grupoaltamar.mx')
            ->where('replyToConfirmed', false));
});

it('does not ask again for the address it already has', function (): void {
    $this->tenant->forceFill(['reply_to' => 'rh@acme.mx', 'reply_to_confirmed_at' => now()])->save();
    $this->actingAs($this->owner);

    saveMail($this->tenant, ['reply_to' => 'rh@acme.mx', 'sender_name' => 'Acme'])->assertSessionHasNoErrors();

    Notification::assertNothingSent();
    expect($this->tenant->refresh()->reply_to_confirmed_at)->not->toBeNull();
});

it('asks again, and stops using it, when the address changes', function (): void {
    $this->tenant->forceFill(['reply_to' => 'rh@acme.mx', 'reply_to_confirmed_at' => now()])->save();
    $this->actingAs($this->owner);

    saveMail($this->tenant, ['reply_to' => 'personal@acme.mx']);

    expect($this->tenant->refresh()->reply_to)->toBe('personal@acme.mx')
        ->and($this->tenant->reply_to_confirmed_at)->toBeNull();
    Notification::assertSentOnDemandTimes(ConfirmReplyToEmail::class, 1);
});

it('lets replies go back to Humetría when the address is left empty, and the trade name be the sender', function (): void {
    $this->tenant->forceFill(['reply_to' => 'rh@acme.mx', 'reply_to_confirmed_at' => now(), 'mail_sender_name' => 'RH'])->save();
    $this->actingAs($this->owner);

    saveMail($this->tenant, [])->assertSessionHasNoErrors()
        ->assertSessionHas(SessionKey::FLASH_DATA, ['toast' => ['type' => 'success', 'message' => 'Correo guardado.']]);

    expect($this->tenant->refresh()->reply_to)->toBeNull()
        ->and($this->tenant->reply_to_confirmed_at)->toBeNull()
        ->and($this->tenant->mail_sender_name)->toBeNull();
    expect(AuditEntry::query()->where('event', 'tenant.reply_to_removed')->count())->toBe(1);
});

it('takes a sender name of up to 80 characters and a valid address', function (array $fields, string $field): void {
    $this->actingAs($this->owner);

    saveMail($this->tenant, $fields)->assertSessionHasErrors($field);
})->with([
    'a sender of 81' => [['sender_name' => str_repeat('a', 81)], 'sender_name'],
    'no address' => [['reply_to' => 'rh-arroba-acme'], 'reply_to'],
]);

it('takes a sender name of exactly 80', function (): void {
    $this->actingAs($this->owner);

    saveMail($this->tenant, ['sender_name' => str_repeat('a', 80)])->assertSessionHasNoErrors();
});

it('sends the link again while the address waits, and only then', function (): void {
    $this->actingAs($this->owner);

    $this->post(route('tenant.brand.reply-to.resend', $this->tenant))->assertSessionHasErrors('reply_to');
    Notification::assertNothingSent();

    $this->tenant->forceFill(['reply_to' => 'rh@acme.mx'])->save();
    $this->post(route('tenant.brand.reply-to.resend', $this->tenant))
        ->assertSessionHasNoErrors()
        ->assertSessionHas(SessionKey::FLASH_DATA, ['toast' => ['type' => 'success', 'message' => 'Te mandamos el enlace otra vez.']]);
    Notification::assertSentOnDemandTimes(ConfirmReplyToEmail::class, 1);

    $this->tenant->forceFill(['reply_to_confirmed_at' => now()])->save();
    $this->post(route('tenant.brand.reply-to.resend', $this->tenant))->assertSessionHasErrors('reply_to');
});

it('refuses RH, and answers 404 to another company', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));
    $this->from('/')->put(route('tenant.brand.mail.update', $this->tenant), ['reply_to' => 'nope'])->assertForbidden()->assertSessionHasNoErrors();
    $this->post(route('tenant.brand.reply-to.resend', $this->tenant))->assertForbidden();

    $this->actingAs(ownerOf(Tenant::factory()->create()));
    $this->put(route('tenant.brand.mail.update', $this->tenant), ['reply_to' => 'x@acme.mx'])->assertNotFound();

    expect($this->tenant->refresh()->reply_to)->toBeNull();
    Notification::assertNothingSent();
});

it('shows the address for replies only on «Marca»: never on another page of the panel nor of the person', function (): void {
    $this->tenant->forceFill(['reply_to' => 'rh-privado@acme.mx', 'reply_to_confirmed_at' => now(), 'mail_sender_name' => 'Remitente Secreto'])->save();
    resolve(App\Modules\Tenancy\Contracts\CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], Carbon\CarbonImmutable::now(config('app.display_timezone')));

    foreach ([$this->owner, memberOf($this->tenant, TenantRole::Hr)] as $member) {
        expect((string) $this->actingAs($member)->get(route('tenant.dashboard', $this->tenant))->assertOk()->getContent())
            ->not->toContain('rh-privado@acme.mx')->not->toContain('Remitente Secreto');
    }

    auth()->logout();

    foreach (['/me/acme', '/me/acme/offline', '/me/acme/manifest.webmanifest'] as $page) {
        expect((string) $this->get($page)->getContent())->not->toContain('rh-privado@acme.mx')->not->toContain('Remitente Secreto');
    }
});

describe('the link', function (): void {
    beforeEach(function (): void {
        $this->actingAs($this->owner);
        saveMail($this->tenant, ['reply_to' => 'rh@acme.mx']);
        auth()->logout();
        $this->link = confirmationLink();
    });

    it('opens, without an account, a page that asks to confirm: a mail scanner that follows it confirms nothing', function (): void {
        $this->get($this->link)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('tenancy/reply-to-confirm')
            ->where('company', 'Grupo Altamar')
            ->where('address', 'rh@acme.mx')
            ->where('confirmed', false)
            ->has('confirmUrl'));

        expect($this->tenant->refresh()->reply_to_confirmed_at)->toBeNull();
    });

    it('confirms the address, and from then on the company\'s emails carry it', function (): void {
        Log::spy();

        $this->post($this->link)->assertRedirect();

        expect($this->tenant->refresh()->reply_to_confirmed_at)->not->toBeNull()
            ->and(resolve(Companies::class)->enter($this->tenant->id)->replyTo)->toBe('rh@acme.mx');
        Log::shouldHaveReceived('info')->with('tenant.reply_to_confirmed', ['tenant_id' => $this->tenant->id]);
        expect(AuditEntry::query()->where('event', 'tenant.reply_to_confirmed')->sole()->metadata)->toBe([]);

        $this->get($this->link)->assertInertia(fn (Assert $page) => $page->where('confirmed', true));
    });

    it('is worth nothing tampered, expired, or once the address changed', function (): void {
        $this->get($this->link.'x')->assertForbidden();
        $this->post($this->link.'x')->assertForbidden();

        $this->travel(8)->days();
        $this->get($this->link)->assertForbidden();
        $this->travelBack();

        $this->tenant->forceFill(['reply_to' => 'otra@acme.mx'])->save();
        $this->get($this->link)->assertNotFound();
        $this->post($this->link)->assertNotFound();

        expect($this->tenant->refresh()->reply_to_confirmed_at)->toBeNull();
    });

    it('lives under its own address, signed, for 7 days', function (): void {
        expect($this->link)->toContain('/reply-to/'.$this->tenant->id.'/confirm?')
            ->toContain('expires=')
            ->toContain('signature=')
            ->and(URL::hasValidSignature(Illuminate\Http\Request::create($this->link)))->toBeTrue();
    });
});

describe('the confirmation email', function (): void {
    it('is retried three times, a minute and five minutes apart, and queued encrypted: it carries a signed link', function (): void {
        $email = new ConfirmReplyToEmail('Grupo Altamar', 'https://humetria.test/reply-to/x/confirm');

        expect($email->tries)->toBe(3)
            ->and($email->backoff())->toBe([60, 300])
            ->and($email)->toBeInstanceOf(Illuminate\Contracts\Queue\ShouldBeEncrypted::class);
    });

    it('tells who asked for it and what confirming does, with the link', function (): void {
        $mail = (new ConfirmReplyToEmail('Grupo Altamar', 'https://humetria.test/reply-to/x/confirm'))->toMail(new AnonymousNotifiable);

        expect($mail->subject)->toBe('Confirma el correo de respuesta de Grupo Altamar')
            ->and($mail->actionText)->toBe('Confirmar dirección')
            ->and($mail->actionUrl)->toBe('https://humetria.test/reply-to/x/confirm')
            ->and(implode(' ', array_map(strval(...), $mail->introLines)))->toContain('Grupo Altamar');
    });
});
