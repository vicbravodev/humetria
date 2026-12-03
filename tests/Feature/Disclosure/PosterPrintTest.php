<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Complaints\Models\ComplaintChannel;
use App\Modules\Disclosure\Actions\IssuePageLink;
use App\Modules\Disclosure\Support\QrCode;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Inertia\Testing\AssertableInertia as Assert;

mutates(App\Modules\Disclosure\Http\Controllers\PosterController::class, App\Modules\Disclosure\Support\PosterPages::class);

// The printed poster of the page of the workers: one letter sheet with the company's brand, the QR and its address, and what it
// promises, all of it true. The address is a credential: printing it goes to the trail, without it. No folio, no signatures.

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme Industrial']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    workIn($this->tenant);
    $this->link = resolve(IssuePageLink::class)->handle($this->hr->id);
    $this->print = route('tenant.disclosure.page.poster.print', $this->tenant);
});

it('prints the poster of the company with the QR to the list of its centers, and audits the printing without the token', function (): void {
    $url = route('workers.show', (string) $this->link->token());

    $this->actingAs($this->hr)->get($this->print)->assertOk()
        ->assertViewIs('disclosure.poster-print')
        ->assertSeeInOrder(['Acme Industrial', 'Para las personas trabajadoras', 'Lo que la empresa le informa sobre su bienestar', 'La política, las medidas y los resultados de la evaluación, en su celular.', 'Escanee con su celular', 'No pide cuenta ni contraseña', 'No guardamos quién entra', 'Hecho con Humetría'])
        ->assertSee(resolve(QrCode::class)->dataUri($url), false)
        ->assertSee('Código QR de la página de Acme Industrial')
        ->assertDontSee('También ahí puede presentar una queja')
        ->assertDontSee('Folio')
        ->assertDontSee('style="', false);

    $entry = AuditEntry::query()->where('event', 'disclosure.poster_printed')->sole();
    expect($entry->subject_id)->toBe($this->link->id)
        ->and($entry->metadata)->toEqual(['version' => $this->link->version])
        ->and(json_encode($entry->metadata))->not->toContain((string) $this->link->token())
        ->and(AuditEntry::query()->where('event', 'disclosure.poster_viewed')->count())->toBe(0);
});

it('prints the poster of one center with its name and the QR to its own page, and promises a complaint only when the channel takes one', function (): void {
    ComplaintChannel::factory()->forTenant($this->tenant->id)->active()->create();
    $url = route('workers.center', [(string) $this->link->token(), $this->plant->id]);

    $this->actingAs($this->hr)->get($this->print.'?center='.$this->plant->id)->assertOk()
        ->assertSeeInOrder(['Acme Industrial', 'Planta Norte', 'Lo que la empresa le informa sobre su bienestar'])
        ->assertSee(resolve(QrCode::class)->dataUri($url), false)
        ->assertSee('Código QR de la página de Planta Norte')
        ->assertSee('También ahí puede presentar una queja');

    expect(AuditEntry::query()->where('event', 'disclosure.poster_printed')->sole()->metadata)->toEqual(['version' => $this->link->version, 'work_center_id' => $this->plant->id]);
});

it('has no printed poster of a center of another company, nor before the link exists', function (): void {
    $foreign = WorkCenter::factory()->for(Tenant::factory()->create())->create();

    $this->actingAs($this->hr)->get($this->print.'?center='.$foreign->id)->assertNotFound();
    $this->actingAs($this->hr)->get($this->print.'?center=no-es-uuid')->assertNotFound();
    App\Modules\Disclosure\Models\PageLink::query()->delete();
    $this->actingAs($this->hr)->get($this->print)->assertNotFound();
    expect(AuditEntry::query()->where('event', 'disclosure.poster_printed')->count())->toBe(0);
});

it('keeps the printed poster to whoever manages the disclosure', function (TenantRole $role): void {
    $this->actingAs(memberOf($this->tenant, $role))->get($this->print)->assertForbidden();
})->with([TenantRole::Viewer, TenantRole::Committee]);

it('gives the screen the address of its printed poster, with the same center', function (): void {
    $screen = route('tenant.disclosure.page.poster', $this->tenant);

    $this->actingAs($this->hr)->get($screen)->assertInertia(fn (Assert $page) => $page->where('printUrl', $this->print));
    $this->actingAs($this->hr)->get($screen.'?center='.$this->plant->id)->assertInertia(fn (Assert $page) => $page->where('printUrl', $this->print.'?center='.$this->plant->id));
});
