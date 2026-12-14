<?php

declare(strict_types=1);

use App\Modules\Organization\Enums\SignupLinkStatus;
use App\Modules\Organization\Http\Controllers\SignupPosterController;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Support\QrImage;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

mutates(SignupPosterController::class);

// The poster of a signup link, to print and hang where the people of its center see it: who it is for, the QR of the link
// with its address to type, and the three steps. Worker-facing: it never names the platform, and never prints the keyword.

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00:00'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme Industrial']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Apodaca']);
    $this->link = SignupLink::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'keyword' => 'LOBO', 'expires_at' => now()->addDays(14)]);
    $this->screen = route('tenant.employees.signup-links.poster', ['tenant' => $this->tenant, 'link' => $this->link->id]);
    $this->print = route('tenant.employees.signup-links.poster.print', ['tenant' => $this->tenant, 'link' => $this->link->id]);
});

it('shows the poster of the link with its center, its QR, its address and where it prints', function (): void {
    $url = $this->link->address();

    $this->actingAs($this->hr)->get($this->screen)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('organization/signup-poster')
            ->where('company', 'Acme Industrial')
            ->where('center', 'Planta Apodaca')
            ->where('url', $url)
            ->where('shortUrl', (string) preg_replace('#^https?://#', '', $url))
            ->where('qr', QrImage::dataUri($url))
            ->where('paused', false)
            ->where('expired', false)
            ->where('printUrl', $this->print)
            ->missing('keyword'));
});

it('says when the link is paused or expired, so RH knows the QR takes nobody now', function (): void {
    $this->link->update(['status' => SignupLinkStatus::Paused, 'expires_at' => now()->subDay()]);

    $this->actingAs($this->hr)->get($this->screen)
        ->assertInertia(fn (Assert $page) => $page->where('paused', true)->where('expired', true));
});

it('prints the poster for the people of the center without naming the platform or the keyword', function (): void {
    $this->actingAs($this->hr)->get($this->print)->assertOk()
        ->assertViewIs('organization.signup-poster-print')
        ->assertSeeInOrder(['Acme Industrial', 'Planta Apodaca', '¿Trabaja en Planta Apodaca?', 'Regístrese desde su celular.', 'Escanee con su celular', 'Escanee el código con la cámara de su celular.', 'Escriba su nombre, su celular y su sexo.', 'Cuando Recursos Humanos apruebe su alta, le llegará la invitación por WhatsApp o por correo.'])
        ->assertSee(QrImage::dataUri($this->link->address()), false)
        ->assertSee('size: letter portrait', false)
        ->assertDontSee('Humetría')
        ->assertDontSee('LOBO')
        ->assertDontSee('style="', false);
});

it('has no poster for a closed link', function (string $route): void {
    $this->link->update(['status' => SignupLinkStatus::Closed, 'closed_at' => now()]);

    $this->actingAs($this->hr)->get(route($route, ['tenant' => $this->tenant, 'link' => $this->link->id]))->assertNotFound();
})->with(['tenant.employees.signup-links.poster', 'tenant.employees.signup-links.poster.print']);

it('keeps the poster to whoever manages the organization', function (string $route): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get(route($route, ['tenant' => $this->tenant, 'link' => $this->link->id]))->assertForbidden();
})->with(['tenant.employees.signup-links.poster', 'tenant.employees.signup-links.poster.print']);

it('has no poster of a link of another company', function (): void {
    $other = Tenant::factory()->create(['slug' => 'otra']);
    $theirs = SignupLink::factory()->create(['tenant_id' => $other->id, 'work_center_id' => WorkCenter::factory()->for($other)->create()->id]);

    $this->actingAs($this->hr)->get(route('tenant.employees.signup-links.poster', ['tenant' => $this->tenant, 'link' => $theirs->id]))->assertNotFound();
});
