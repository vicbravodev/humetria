<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Assistant\Support\AssistantScopeFactory;
use App\Modules\Assistant\Support\Readers\BrandReader;
use App\Modules\Assistant\Tools\GetComplianceOverview;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;

mutates(BrandReader::class);

/*
 * «Marca» is something the company has (CLAUDE.md, «Humi está al corriente»): Humi tells the owner what of it is in place,
 * in states only (a logo, an accent, the app's icon, an address for replies confirmed), never a file nor an address.
 */

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    $this->owner = ownerOf($this->tenant);
});

/** The sentence that gives the owner the address of the company's own sign-in (M4). */
function signInLine(Tenant $tenant): string
{
    return 'La entrada al panel con tu marca, para compartirla con tu equipo, es '.route('company.login', $tenant->slug).'.';
}

/** @return array<string, string>|null the brand line of the overview for `$user`, null when it is not told */
function brandLine(Tenant $tenant, User $user): ?array
{
    workIn($tenant);
    $rows = toolCard(GetComplianceOverview::class, resolve(AssistantScopeFactory::class)->make($user))['rows'];

    return array_values(array_filter($rows, fn (array $row): bool => $row['key'] === 'brand'))[0] ?? null;
}

it('tells the owner a company with no brand of its own yet, and that the app\'s icon goes first', function (): void {
    expect(brandLine($this->tenant, $this->owner))->toMatchArray([
        'label' => 'Marca',
        'state' => 'not_applicable',
        'stateLabel' => 'Informativo',
        'link' => "/admin/{$this->tenant->slug}/brand",
        'summary' => 'Sin logo ni color propio: tus páginas y correos muestran tu nombre y el verde de Humetría. La app de tu gente usa el ícono de Humetría: súbelo antes de que la instalen (en iPhone el ícono no cambia después). Las respuestas a tus correos llegan a Humetría. '.signInLine($this->tenant),
    ]);
});

it('tells the owner what of the brand is in place, without a file nor an address', function (): void {
    $this->tenant->forceFill([
        'logo_path' => 'logos/a.png', 'logo_dark_path' => 'logos/b.png', 'brand_color' => '#1f3a8a',
        'app_icon_path' => 'icons/x/y', 'reply_to' => 'rh@acme.mx', 'reply_to_confirmed_at' => now(),
    ])->save();

    $line = brandLine($this->tenant, $this->owner);

    expect($line['summary'] ?? '')->toBe('Tienes logo (también para modo oscuro) y color propio. La app de tu gente lleva tu ícono. Las respuestas a tus correos llegan a la dirección que confirmaste. '.signInLine($this->tenant))
        ->not->toContain('rh@acme.mx')
        ->not->toContain('logos/');
});

it('tells the owner an address for replies still waits for its link', function (): void {
    $this->tenant->forceFill(['logo_path' => 'logos/a.png', 'reply_to' => 'rh@acme.mx'])->save();

    expect(brandLine($this->tenant, $this->owner)['summary'] ?? '')
        ->toBe('Tienes logo; sin color propio, el verde de Humetría. La app de tu gente usa el ícono de Humetría: súbelo antes de que la instalen (en iPhone el ícono no cambia después). La dirección para respuestas espera que alguien abra su enlace: mientras, llegan a Humetría. '.signInLine($this->tenant));
});

it('tells the owner the full address of the company\'s own sign-in, to share with the people of the panel', function (): void {
    $this->tenant->forceFill(['slug' => 'acme'])->save();

    expect(brandLine($this->tenant, $this->owner)['summary'] ?? '')
        ->toEndWith('La entrada al panel con tu marca, para compartirla con tu equipo, es '.url('/admin/acme/login').'.')
        ->toContain('://');
});

it('tells only the owner, who is the one that can change it', function (): void {
    expect(brandLine($this->tenant, memberOf($this->tenant, TenantRole::Hr)))->toBeNull();
});
