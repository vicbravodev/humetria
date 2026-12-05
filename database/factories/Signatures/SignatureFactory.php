<?php

declare(strict_types=1);

namespace Database\Factories\Signatures;

use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Models\Signature;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * An acta a person signed with their key, with a short stroke, over a policy.
 *
 * @extends Factory<Signature>
 */
final class SignatureFactory extends Factory
{
    protected $model = Signature::class;

    /**
     * @return array<model-property<Signature>, mixed>
     */
    public function definition(): array
    {
        $stroke = ['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [10, 10]]]];

        return [
            'tenant_id' => TenantFactory::new(),
            'signer_employee_id' => Str::uuid()->toString(),
            'signer_user_id' => null,
            'signer_name' => 'Ana López',
            'kind' => 'disclosure.policy',
            'reference' => Str::uuid()->toString(),
            'title' => 'Política de prevención de riesgos psicosociales',
            'text' => 'Recibí la política de prevención de riesgos psicosociales.',
            'file_sha256' => null,
            'stroke' => $stroke,
            'stroke_sha256' => hash('sha256', json_encode($stroke, JSON_THROW_ON_ERROR)),
            'manifest_sha256' => hash('sha256', Str::random(32)),
            'method' => SignatureMethod::WorkerKey,
            'key_credential_id' => Str::random(22),
            'key_public_key' => base64_encode(Str::random(77)),
            'key_user_handle' => Str::random(16),
            'assertion' => ['id' => Str::random(22), 'type' => 'public-key', 'response' => ['signature' => Str::random(64)]],
            'badge_id' => null,
            'verification_code' => Str::upper(Str::random(12)),
            'signed_at' => now(),
        ];
    }

    /** Signed by an account (of the Comisión, say) with its passkey. */
    public function account(): self
    {
        return $this->state(['method' => SignatureMethod::AccountKey, 'signer_employee_id' => null, 'signer_user_id' => fake()->unique()->numberBetween(1, 1_000_000)]);
    }

    /** Signed on the work center's tablet with the person's badge and PIN: no key answer. */
    public function badge(): self
    {
        return $this->state(['method' => SignatureMethod::Badge, 'key_credential_id' => null, 'key_public_key' => null, 'key_user_handle' => null, 'assertion' => null, 'badge_id' => Str::uuid()->toString()]);
    }
}
