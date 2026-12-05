<?php

declare(strict_types=1);

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Http\Middleware\RequireNoKey;
use App\Modules\WorkerAccess\Http\Middleware\RequireWorkerSession;
use App\Modules\WorkerAccess\Http\Middleware\ResolveWorkerTenant;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Route;

mutates(RequireNoKey::class);

/*
 * A confirmation without a signature (spec §6) is only for whoever has no key: a person with a key in use signs the document
 * with it, so the old one-touch form (alias `worker.keyless`, after RequireWorkerSession) sends them to the page to sign.
 */
beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana López']);

    // A one-touch confirmation of a module, as it declares it: the company, the session, then no key; the page to sign by name.
    Route::middleware(['web', ResolveWorkerTenant::class, RequireWorkerSession::class, 'worker.keyless:worker.test.document'])->group(function (): void {
        Route::post('me/{tenant:slug}/document/acknowledge', fn (): string => 'confirmado')->name('worker.test.acknowledge');
    });
    Route::get('me/{tenant:slug}/document', fn (): string => 'el documento')->name('worker.test.document');
    Route::getRoutes()->refreshNameLookups();
});

it('lets a person without a key through', function (): void {
    $slug = asPerson($this->ana->id);
    // A revoked key is no key in use.
    WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'revoked_at' => now()]);

    $this->post("/me/{$slug}/document/acknowledge")->assertOk()->assertSee('confirmado');
});

it('refuses a person with a key in use with 409 and a link to sign', function (): void {
    $slug = asPerson($this->ana->id);
    WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $sign = route('worker.test.document', $slug);

    $this->post("/me/{$slug}/document/acknowledge")->assertStatus(409)
        ->assertHeader('X-Inertia-Location', $sign)
        ->assertJson(['message' => 'Usted tiene su llave: firme este documento con ella.', 'url' => $sign]);
});

it('counts only the keys of the person of the session', function (): void {
    $slug = asPerson($this->ana->id);
    $beto = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $beto->id]);

    $this->post("/me/{$slug}/document/acknowledge")->assertOk();
});
