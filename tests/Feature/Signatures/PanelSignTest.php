<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\ActaPrint;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Tests\Support\FakeSignableSource;

mutates(ActaPrint::class);

beforeEach(function (): void {
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    $this->tenant = Tenant::factory()->create();
    $this->rosa = memberOf($this->tenant, TenantRole::Viewer);

    $this->source = new FakeSignableSource;
    app()->instance(FakeSignableSource::class, $this->source);
    app()->tag([FakeSignableSource::class], SignableSource::TAG);
});

it('prints the acta only with the source\'s ability and audits it', function (): void {
    workIn($this->tenant);
    $theirs = Signature::factory()->account()->create(['tenant_id' => $this->tenant->id, 'kind' => FakeSignableSource::KIND, 'signer_name' => 'Bruno Díaz', 'text' => 'Texto de la evaluación 7.']);
    $own = Signature::factory()->account()->create(['tenant_id' => $this->tenant->id, 'kind' => FakeSignableSource::KIND, 'signer_user_id' => $this->rosa->id, 'signer_name' => 'Rosa']);
    $owner = ownerOf($this->tenant);

    $this->actingAs($this->rosa)->get(route('tenant.signatures.print', [$this->tenant, $theirs->id]))->assertForbidden();
    expect(AuditEntry::query()->where('event', 'signatures.printed')->count())->toBe(0);

    $this->actingAs($this->rosa)->get(route('tenant.signatures.print', [$this->tenant, $own->id]))->assertOk()->assertSee('Rosa');
    $this->actingAs($owner)->get(route('tenant.signatures.print', [$this->tenant, $theirs->id]))->assertOk()
        ->assertSee('Acta de firma')
        ->assertSee('Texto de la evaluación 7.')
        ->assertSee('Bruno Díaz')
        ->assertSee($theirs->manifest_sha256)
        ->assertSee(SignatureFolio::of($theirs))
        ->assertSee('Firmado con su llave');

    expect(AuditEntry::query()->where('event', 'signatures.printed')->pluck('subject_id')->all())->toEqualCanonicalizing([$own->id, $theirs->id]);
});

it('prints no acta of another company', function (): void {
    $other = Tenant::factory()->create();
    $acta = Signature::factory()->account()->create(['tenant_id' => $other->id, 'kind' => FakeSignableSource::KIND]);

    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.signatures.print', [$this->tenant, $acta->id]))->assertNotFound();
});
