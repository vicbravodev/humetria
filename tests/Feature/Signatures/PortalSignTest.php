<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\ActaPrint;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Signatures\Support\SignPages;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Encryption\Encrypter;
use Tests\Support\FakeSignableSource;

mutates(SignPages::class, ActaPrint::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana López']);
    $this->bruno = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Bruno Díaz']);

    $this->source = new FakeSignableSource;
    app()->instance(FakeSignableSource::class, $this->source);
    app()->tag([FakeSignableSource::class], SignableSource::TAG);
});

it('prints only the person\'s own acta', function (): void {
    $own = Signature::factory()->create(['tenant_id' => $this->tenant->id, 'signer_employee_id' => $this->ana->id, 'signer_name' => 'Ana López', 'text' => 'Recibí la política 7.']);
    $theirs = Signature::factory()->create(['tenant_id' => $this->tenant->id, 'signer_employee_id' => $this->bruno->id, 'signer_name' => 'Bruno Díaz']);
    $slug = asPerson($this->ana->id);

    $this->get(route('signatures.portal.print', [$slug, $own->id]))->assertOk()
        ->assertSee('Acta de firma')
        ->assertSee('Recibí la política 7.')
        ->assertSee('Ana López')
        ->assertSee(SignatureFolio::of($own))
        ->assertSee($own->manifest_sha256)
        ->assertSee('<svg', false);
    $this->get(route('signatures.portal.print', [$slug, $theirs->id]))->assertNotFound();
    $this->get(route('signatures.portal.print', [$slug, '0b8a3f43-5c1e-4b8d-9a65-2f1d3c4b5a69']))->assertNotFound();

    expect(AuditEntry::query()->where('event', 'signatures.printed')->sole()->subject_id)->toBe($own->id);
});

it('prints an acta signed without a stroke, and says when its text cannot be read', function (): void {
    $acta = Signature::factory()->create(['tenant_id' => $this->tenant->id, 'signer_employee_id' => $this->ana->id, 'stroke' => null, 'text' => 'Recibí la política 7.']);
    $slug = asPerson($this->ana->id);
    Signature::encryptUsing(new Encrypter(random_bytes(32), 'aes-256-cbc'));

    try {
        $this->get(route('signatures.portal.print', [$slug, $acta->id]))->assertOk()
            ->assertSee('Sin trazo: firmó solo con su llave')
            ->assertSee('El texto de este documento no está disponible')
            ->assertDontSee('Recibí la política 7.');
    } finally {
        Signature::encryptUsing(null);
    }
});

it('a visitor without the person\'s session goes to enter', function (): void {
    $acta = Signature::factory()->create(['tenant_id' => $this->tenant->id, 'signer_employee_id' => $this->ana->id]);

    $this->get(route('signatures.portal.print', ['acme', $acta->id]))->assertRedirect();
});
