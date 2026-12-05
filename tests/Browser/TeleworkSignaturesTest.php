<?php

declare(strict_types=1);

use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Telework\Actions\DeclareApplicability;
use App\Modules\Telework\Actions\RequestAcknowledgements;
use App\Modules\Telework\Enums\DocumentKind;
use App\Modules\Telework\Models\TeleworkDocument;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Telework\EquipmentItemFactory;
use Database\Factories\Telework\TeleworkerFactory;
use Database\Factories\Telework\VisitAuthorizationFactory;
use Database\Factories\Telework\WorkplaceFactory;

/*
 * What NOM-037 asks a person to confirm, once they hold a key, is signed (spec «Firma por documento» §7): their portal offers
 * to read and sign the document and the visit, and says the equipment's answer is signed next. The «no aplica» certificate,
 * signed by its declarer, shows its acta instead of the line to sign by hand.
 */
it('offers a person with a key to sign what NOM-037 asks of them', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme']);
    $center = WorkCenter::factory()->for($tenant)->create();
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, 'name' => 'Ana Ruiz']);
    workIn($tenant);
    $teleworker = TeleworkerFactory::new()->active()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'work_center_id' => $center->id]);
    $workplace = WorkplaceFactory::new()->create(['tenant_id' => $tenant->id, 'teleworker_id' => $teleworker->id]);
    VisitAuthorizationFactory::new()->create(['tenant_id' => $tenant->id, 'workplace_id' => $workplace->id]);
    EquipmentItemFactory::new()->create(['tenant_id' => $tenant->id, 'teleworker_id' => $teleworker->id]);
    $document = TeleworkDocument::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, 'kind' => DocumentKind::Policy]);
    resolve(RequestAcknowledgements::class)->handle([$document->id]);
    WorkerCredential::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id]);

    $page = visitPage('telework/portal-section', "/me/{$tenant->slug}/telework", $dark, $mobile, enteringTo($ana->id, 'Su teletrabajo'))
        ->assertSee('Documentos por confirmar')
        ->assertSee('Léalo y firme que lo leyó')
        ->assertSee('Para autorizar, va a trazar su firma')
        ->assertSee('Después va a trazar su firma')
        ->assertDontSee('Confirmo que lo leí')
        ->assertDontSee('Autorizo la visita');

    expect(count($page->page()->locator('text=Leer y firmar')->all()))->toBe(2);
})->with(['light' => [false, false], 'dark' => [true, false], 'phone' => [false, true]]);

it('shows a signed «no aplica» certificate with its acta instead of the line to sign by hand', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    $center = WorkCenter::factory()->for($tenant)->create(['name' => 'Oficinas Monterrey']);
    $profile = resolve(DeclareApplicability::class)->handle($center->id, false, (int) auth()->id());
    $acta = Signature::factory()->create(['tenant_id' => $tenant->id, 'kind' => 'telework.certificate', 'reference' => $profile->id, 'signer_employee_id' => null, 'signer_user_id' => auth()->id()]);
    $profile->forceFill(['certificate_signature_id' => $acta->id])->save();

    visitPage('telework/certificate', "{$url}/telework/centers/{$center->id}/certificate", $dark, $mobile)
        ->assertSee('Ver el acta de firma')
        ->assertSee('Firmado con su llave')
        ->assertSee(SignatureFolio::of($acta))
        ->assertDontSee('Firmar la constancia');
})->with(['light' => [false, false], 'dark' => [true, false], 'phone' => [false, true]]);
