<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Complaints\Notifications\ComplaintsDigest;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\CompanySignInLink;

mutates(CompanySignInLink::class);

// M4: a company's email that sends someone into its panel goes through the company's own sign-in, which takes them to the
// page once they are in (or at once, with a session).
it('sends a link into the company\'s panel through its own sign-in', function (string $url, string $to): void {
    expect(CompanySignInLink::to(url($url), 'acme'))->toBe(route('company.login', ['tenant' => 'acme', 'to' => $to]));
})->with([
    'its home' => ['/admin/acme', '/admin/acme'],
    'a page with its query' => ['/admin/acme/complaints?estado=abiertos', '/admin/acme/complaints?estado=abiertos'],
]);

it('leaves alone every other link', function (string $url, ?string $slug): void {
    $url = str_starts_with($url, '/') ? url($url) : $url;

    expect(CompanySignInLink::to($url, $slug))->toBe($url);
})->with([
    'an invitation' => ['/admin/invitations/abc', 'acme'],
    'another company' => ['/admin/beta/complaints', 'acme'],
    'a company whose slug starts the same' => ['/admin/acmex', 'acme'],
    'the portal' => ['/me/acme/inicio', 'acme'],
    'another host' => ['https://evil.test/admin/acme', 'acme'],
    'an email of no company' => ['/admin/acme', null],
]);

it('puts the company\'s own sign-in behind the button of its emails', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    $company = resolve(Companies::class)->enter($tenant->id);
    $html = (string) (new ComplaintsDigest($company, 'Cora', 1, ['Un caso nuevo'], route('tenant.complaints.index', 'acme')))->toMail(new User)->render();

    expect($html)->toContain(e(route('company.login', ['tenant' => 'acme', 'to' => '/admin/acme/complaints'])))
        ->not->toContain('href="'.route('tenant.complaints.index', 'acme').'"');
});
