<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\AbbreviatedName;
use App\Modules\Signatures\Support\DocumentKinds;
use App\Modules\Signatures\Support\StoredAssertion;
use App\Modules\Tenancy\Contracts\Companies;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public page the QR of a printed acta opens (/v/{code}): no account, no session, no cookie; the random code is the only
 * key. It says whose company, what kind of document, when, how, the hash, the signer's initials and whether the acta still
 * proves itself; never its text, its stroke, its title nor the full name. Any company's acta, by its code alone; an unknown
 * code is the plain 404 of any address.
 */
final class VerificationController extends Controller
{
    public function show(string $code, Companies $companies): Response
    {
        $acta = Signature::query()->withoutGlobalScope('tenant')->where('verification_code', $code)->first() ?? abort(404);
        $company = $companies->enter($acta->tenant_id);

        return Inertia::render('signatures/verify', [
            'acta' => [
                'company' => $company->tradeName,
                'kind' => DocumentKinds::label($acta->kind),
                'signedAt' => $acta->signed_at->setTimezone(config()->string('app.display_timezone'))->isoFormat('D [de] MMMM [de] YYYY, HH:mm').' (hora de México)',
                'method' => $acta->method->label(),
                'signer' => AbbreviatedName::of($acta->signer_name),
                'hash' => $acta->manifest_sha256,
            ],
            'verdict' => self::verdict($acta),
        ]);
    }

    /**
     * Whether the acta still proves itself, said plainly: a tablet acta has no key to check, and one whose text can no
     * longer be decrypted is checked against its stored hashes alone.
     *
     * @return array{verifies: bool, title: string, detail: string}
     */
    private static function verdict(Signature $acta): array
    {
        return match (true) {
            ! StoredAssertion::holds($acta) => ['verifies' => false, 'title' => 'La firma no verifica', 'detail' => 'El registro no coincide con su huella o la llave no firmó esa huella. No lo tome como válido: pida a la empresa el original.'],
            ! StoredAssertion::textReadable($acta) => ['verifies' => true, 'title' => 'La huella verifica', 'detail' => 'El registro coincide con la huella guardada, pero el texto del documento ya no está disponible para compararlo.'],
            $acta->method === SignatureMethod::Badge => ['verifies' => true, 'title' => 'El registro verifica', 'detail' => 'Se firmó en la tableta con gafete y PIN: se comprobó la huella del registro. No hay llave de acceso que comprobar.'],
            default => ['verifies' => true, 'title' => 'La firma verifica', 'detail' => 'El registro coincide con su huella y la firma de la llave de acceso corresponde a esa huella.'],
        };
    }
}
