<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Organization\Models\Employee;
use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignatureResult;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Data\Stroke;
use App\Modules\WorkerAccess\Contracts\WorkerKeys;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Illuminate\Testing\TestResponse;
use LogicException;

/**
 * A person signs a document in their pages, as the page does: a key linked as WorkerAccess links it, then the stroke, then the
 * key's answer; or at the center's tablet with their badge and PIN. For the tests of the modules whose documents a person signs.
 * The caller enters as the person first (`asPerson`).
 */
final class PortalSigning
{
    public const array STROKE = ['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [10, 10], [20, 5]]]];

    /** A phone holding a key of `$person`. */
    public static function phone(Employee $person): SoftAuthenticator
    {
        config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
        $phone = new SoftAuthenticator;
        $keys = resolve(WorkerKeys::class);
        $key = $keys->verifyRegistration($person->id, $phone->create($keys->registrationOptions($person->id, 'Persona')));
        WorkerCredential::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'credential_id' => $key?->credentialId, 'public_key' => $key?->publicKey]);

        return $phone;
    }

    /**
     * The addresses of signing `$reference` of `$kind` in the pages of `$slug`.
     *
     * @return array{show: string, options: string, store: string}
     */
    public static function urls(string $slug, string $kind, string $reference): array
    {
        $at = ['tenant' => $slug, 'kind' => $kind, 'reference' => $reference];

        return ['show' => route('signatures.portal.show', $at), 'options' => route('signatures.portal.options', $at), 'store' => route('signatures.portal.store', $at)];
    }

    /** Begins the signature (with a stroke) and gives what `options` answered. */
    public static function begin(string $slug, string $kind, string $reference): TestResponse
    {
        return test()->postJson(self::urls($slug, $kind, $reference)['options'], ['stroke' => self::STROKE]);
    }

    /** `$person` signs with `$phone`: begin, then the key's answer. */
    public static function sign(Employee $person, string $slug, string $kind, string $reference, SoftAuthenticator $phone): TestResponse
    {
        $begun = self::begin($slug, $kind, $reference)->assertOk()->json();

        return self::complete($person, $slug, $kind, $reference, $phone, $begun);
    }

    /**
     * Completes a signature begun (`$begun`, what `options` answered) with the key `$phone` holds.
     *
     * @param  array<mixed>  $begun
     */
    public static function complete(Employee $person, string $slug, string $kind, string $reference, SoftAuthenticator $phone, array $begun): TestResponse
    {
        $options = is_array($begun['options'] ?? null) ? $begun['options'] : [];

        return test()->postJson(self::urls($slug, $kind, $reference)['store'], ['pending' => $begun['pending'] ?? null, 'credential' => $phone->get($options, $person->id)]);
    }

    /** `$person` signs at the center's tablet the first of their documents `$source` lists, with the badge and the PIN. */
    public static function atTablet(Employee $person, SignableSource $source): SignatureResult
    {
        $badge = WorkerBadge::factory()->withCode('K7M2Q9XR4T8P')->withPin('482913')->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id]);
        [$document] = $source->pendingFor(Signer::person($person->id));

        return resolve(DocumentSignatures::class)->signWithBadge($document, $badge->id, $person->id, Stroke::fromInput(self::STROKE) ?? throw new LogicException, fn (string $id, $frozen): bool => $source->signed($frozen, Signer::person($person->id), $id));
    }
}
