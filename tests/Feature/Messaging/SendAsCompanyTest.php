<?php

declare(strict_types=1);

use App\Modules\Demos\Notifications\DemoRequested;
use App\Modules\Messaging\Listeners\SendAsCompany;
use App\Modules\Seating\Notifications\SeatingDigest;
use App\Modules\Tenancy\Data\CompanySummary;
use App\Modules\Tenancy\Enums\TenantRestriction;
use App\Modules\Tenancy\Notifications\CompanyRestricted;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

mutates(SendAsCompany::class);

/** The sender of the last email the array mailer delivered. */
function lastSender(): Address
{
    $messages = app('mailer')->getSymfonyTransport()->messages();
    $email = $messages[count($messages) - 1]->getOriginalMessage();

    return $email instanceof Email ? $email->getFrom()[0] : throw new RuntimeException('No email was delivered.');
}

beforeEach(function (): void {
    config(['mail.from' => ['address' => 'avisos@humetria.mx', 'name' => 'Humetría']]);
    $this->company = new CompanySummary('t', 'Autopartes Demo', 'autopartes', false);
});

it('sends the email of a company with its trade name, from the verified address of the platform', function (): void {
    Notification::route('mail', 'ana@autopartes.mx')->notifyNow(new SeatingDigest($this->company, 'Ana', ['Una línea'], 'https://humetria.test/admin/autopartes'));

    expect(lastSender()->getName())->toBe('Autopartes Demo')
        ->and(lastSender()->getAddress())->toBe('avisos@humetria.mx');
});

it('keeps the platform as the sender of what the platform tells a company, though it wears the company\'s logo', function (): void {
    Notification::route('mail', 'ana@autopartes.mx')->notifyNow(new CompanyRestricted($this->company, TenantRestriction::ReadOnly, 'Falta de pago', null));

    expect(lastSender()->getName())->toBe('Humetría')
        ->and(lastSender()->getAddress())->toBe('avisos@humetria.mx');
});

it('keeps the platform as the sender of an email of no company', function (): void {
    Notification::route('mail', 'ventas@humetria.mx')->notifyNow(new DemoRequested('Autopartes Demo', 'Ana', 'r-1'));

    expect(lastSender()->getName())->toBe('Humetría');
});

/** The reply-to addresses of the last email the array mailer delivered. */
function lastReplyTo(): array
{
    $messages = app('mailer')->getSymfonyTransport()->messages();
    $email = $messages[count($messages) - 1]->getOriginalMessage();

    return $email instanceof Email ? array_map(fn (Address $address): string => $address->getAddress(), $email->getReplyTo()) : throw new RuntimeException('No email was delivered.');
}

it('sends in the sender name the company gave, and its people\'s replies to the address it confirmed', function (): void {
    $company = new CompanySummary('t', 'Autopartes Demo', 'autopartes', false, senderName: 'RH Autopartes', replyTo: 'rh@autopartes.mx');

    Notification::route('mail', 'ana@autopartes.mx')->notifyNow(new SeatingDigest($company, 'Ana', ['Una línea'], 'https://humetria.test/admin/autopartes'));

    expect(lastSender()->getName())->toBe('RH Autopartes')
        ->and(lastSender()->getAddress())->toBe('avisos@humetria.mx')
        ->and(lastReplyTo())->toBe(['rh@autopartes.mx']);
});

it('adds no reply-to while the company has none confirmed', function (): void {
    Notification::route('mail', 'ana@autopartes.mx')->notifyNow(new SeatingDigest($this->company, 'Ana', ['Una línea'], 'https://humetria.test/admin/autopartes'));

    expect(lastReplyTo())->toBe([]);
});

it('keeps the platform\'s sender and no reply-to on what the platform tells a company', function (): void {
    $company = new CompanySummary('t', 'Autopartes Demo', 'autopartes', false, senderName: 'RH Autopartes', replyTo: 'rh@autopartes.mx');

    Notification::route('mail', 'ana@autopartes.mx')->notifyNow(new CompanyRestricted($company, TenantRestriction::ReadOnly, 'Falta de pago', null));

    expect(lastSender()->getName())->toBe('Humetría')
        ->and(lastReplyTo())->toBe([]);
});
