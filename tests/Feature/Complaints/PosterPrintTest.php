<?php

declare(strict_types=1);

use App\Modules\Complaints\Models\ComplaintChannel;
use App\Modules\Complaints\Support\QrCodeImage;
use App\Modules\Tenancy\Data\BrandPalette;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Inertia\Testing\AssertableInertia as Assert;

mutates(App\Modules\Complaints\Http\Controllers\PosterController::class);

// The printed poster of the channel: one letter sheet of its own with the company's brand, the QR and its address to type,
// what can be told there and the days to the answer. A poster, not a record: no folio, no signatures, no running head.

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme Industrial']);
    $this->owner = memberOf($this->tenant, TenantRole::Owner);
    $this->channel = ComplaintChannel::factory()->forTenant($this->tenant->id)->active()->create(['resolve_within_days' => 20]);
    $this->url = route('tenant.complaints.poster.print', $this->tenant);
});

it('prints the poster with the company, the QR of the channel, its address broken between its parts and the days to the answer', function (): void {
    $address = (string) preg_replace('#^https?://#', '', $this->channel->publicUrl());

    $this->actingAs($this->owner)->get($this->url)->assertOk()
        ->assertViewIs('complaints.poster-print')
        ->assertSeeInOrder(['Acme Industrial', 'Quejas y denuncias', '¿Algo no está bien en su trabajo?', 'Le respondemos en 20 días.', 'Escanee con su celular', 'Mal ambiente de trabajo', 'Violencia laboral', 'Un hecho muy grave que le afectó', 'Hecho con Humetría'])
        ->assertSee(resolve(QrCodeImage::class)->dataUri($this->channel->publicUrl()), false)
        ->assertSee(implode('<wbr>', array_map(fn (string $part, int $index): string => '<span>'.$part.($index === substr_count($address, '/') ? '' : '/').'</span>', explode('/', $address), array_keys(explode('/', $address)))), false)
        ->assertSee('size: letter portrait', false)
        ->assertDontSee('Folio')
        ->assertDontSee('firma')
        ->assertDontSee('style="', false);
});

it('wears the logo and accent of the company, and its initials where it has no logo', function (): void {
    $html = (string) $this->actingAs($this->owner)->get($this->url)->getContent();
    expect($html)->toContain('<span class="initials">AI</span>')->not->toContain('<img class="logo"');

    $this->tenant->update(['logo_path' => 'logos/x/a.png', 'logo_width' => 100, 'logo_height' => 40, 'brand_color' => '#6a1b9a', 'trade_name' => 'La "Mejor" </style> SA']);
    $html = (string) $this->actingAs($this->owner)->get($this->url)->getContent();

    expect($html)->toMatch('/<img class="logo" src="[^"]*logos\/x\/a\.png"/')
        ->toContain(':root{--primary:'.BrandPalette::from('#6a1b9a')->light.';')
        ->not->toContain('</style> SA');
});

it('prints the poster of a paused channel too, as the screen shows it', function (): void {
    $this->channel->forceFill(['paused_at' => now()])->save();

    $this->actingAs($this->owner)->get($this->url)->assertOk()->assertSee('¿Algo no está bien en su trabajo?');
});

it('has no poster to print for a channel that was never activated', function (): void {
    $this->channel->forceFill(['enabled_at' => null, 'published_on' => null])->save();

    $this->actingAs($this->owner)->get($this->url)->assertNotFound();
});

it('keeps the printed poster to the people who manage the channel', function (TenantRole $role): void {
    $this->actingAs(memberOf($this->tenant, $role))->get($this->url)->assertForbidden();
})->with([TenantRole::Viewer, TenantRole::Committee, TenantRole::Complaints]);

it('prints only the poster of the company of the panel', function (): void {
    $other = Tenant::factory()->create(['slug' => 'otra', 'trade_name' => 'Otra SA']);

    $this->actingAs($this->owner)->get(route('tenant.complaints.poster.print', $other))->assertNotFound();
});

it('gives the screen the address of its printed poster', function (): void {
    $this->actingAs($this->owner)->get(route('tenant.complaints.poster', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page->where('printUrl', $this->url));
});
