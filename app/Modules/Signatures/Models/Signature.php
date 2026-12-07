<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Signatures\Enums\SignatureMethod;
use Carbon\CarbonImmutable;
use Database\Factories\Signatures\SignatureFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The acta of a signed document: who signed (a person or an account) with their name of that moment, the document and its
 * frozen text (encrypted), the hash of its canonical manifest, the stroke (coordinates only) and how it was signed: with a
 * key, a copy of its public key, its whole answer and where it signed (relying party and origin), so it verifies again after
 * the key is revoked or deleted or the domain changes; on the tablet, the badge. No IP address. Insert-only: a trigger refuses updates, deletes and truncates (the demo company's rows
 * may be deleted, to reset it). The id is a random UUID v4, never ordered by time.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $signer_employee_id
 * @property int|null $signer_user_id
 * @property string $signer_name
 * @property string $kind
 * @property string $reference
 * @property string $title
 * @property string $text
 * @property string $text_sha256
 * @property string|null $file_sha256
 * @property array{w: int, h: int, strokes: list<list<array{int, int}>>}|null $stroke
 * @property string|null $stroke_sha256
 * @property string $manifest_sha256
 * @property SignatureMethod $method
 * @property string|null $key_credential_id
 * @property string|null $key_public_key
 * @property string|null $key_user_handle a person's id as written; an account's handle (binary) in base64url
 * @property array<string, mixed>|null $assertion
 * @property string|null $key_rp_id
 * @property string|null $key_origin
 * @property string|null $badge_id
 * @property string $verification_code
 * @property CarbonImmutable $signed_at
 */
#[Fillable(['tenant_id', 'signer_employee_id', 'signer_user_id', 'signer_name', 'kind', 'reference', 'title', 'text', 'text_sha256', 'file_sha256', 'stroke', 'stroke_sha256', 'manifest_sha256', 'method', 'key_credential_id', 'key_public_key', 'key_user_handle', 'assertion', 'key_rp_id', 'key_origin', 'badge_id', 'verification_code', 'signed_at'])] // @pest-mutate-ignore: RemoveArrayItem
#[WithoutTimestamps]
#[UseFactory(SignatureFactory::class)]
final class Signature extends Model
{
    /** @use HasFactory<SignatureFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'text' => 'encrypted',
            'stroke' => 'array',
            'assertion' => 'array',
            'method' => SignatureMethod::class,
            'signed_at' => 'immutable_datetime',
        ];
    }
}
