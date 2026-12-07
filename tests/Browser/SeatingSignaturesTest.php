<?php

declare(strict_types=1);

use App\Modules\Seating\Actions\DeclareProfile;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;

/*
 * The «no aplica» certificate of Ley Silla once its declarer signed it (spec «Firma por documento» §7): on screen, as printed,
 * the level, the day and the folio of its acta take the place of the line to sign by hand.
 */
it('shows a signed certificate with its acta instead of the line to sign by hand', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    $center = WorkCenter::factory()->for($tenant)->create(['name' => 'Oficinas Monterrey']);
    $profile = resolve(DeclareProfile::class)->handle($center->id, null, true, null, (int) auth()->id());
    $acta = Signature::factory()->create(['tenant_id' => $tenant->id, 'kind' => 'seating.certificate', 'reference' => $profile->id, 'signer_employee_id' => null, 'signer_user_id' => auth()->id()]);
    $profile->forceFill(['certificate_signature_id' => $acta->id])->save();

    visitPage('seating/certificate', "{$url}/seating/centers/{$center->id}/certificate", $dark, $mobile)
        ->assertSee('Ver el acta de firma')
        ->assertSee('Firmado con su llave')
        ->assertSee(SignatureFolio::of($acta))
        ->assertDontSee('Nombre y firma de quien declara')
        ->assertDontSee('Firmar la constancia');
})->with(['light' => [false, false], 'dark' => [true, false], 'phone' => [false, true]]);
