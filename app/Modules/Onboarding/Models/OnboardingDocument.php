<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\RejectionReason;
use Carbon\CarbonImmutable;
use Database\Factories\Onboarding\OnboardingDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A document of a file: its name and whether it is required as the requirement said when the file opened, the file the
 * person handed in (on the private disk), the CURP read from it when it is the «CURP» document, and RH's review.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $onboarding_file_id
 * @property string|null $document_requirement_id
 * @property string $name
 * @property bool $required
 * @property int $position
 * @property DocumentStatus $status
 * @property string|null $path
 * @property string|null $mime
 * @property int|null $bytes
 * @property string|null $original_name
 * @property CarbonImmutable|null $uploaded_at
 * @property CarbonImmutable|null $reviewed_at
 * @property int|null $reviewed_by_user_id
 * @property RejectionReason|null $rejection_reason
 * @property string|null $rejection_note
 * @property string|null $read_curp the CURP read from its PDF, when it is the «CURP» document (encrypted)
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'onboarding_file_id', 'document_requirement_id', 'name', 'required', 'position', 'status', 'path', 'mime', 'bytes', 'original_name', 'uploaded_at', 'reviewed_at', 'reviewed_by_user_id', 'rejection_reason', 'rejection_note', 'read_curp'])]
#[UseFactory(OnboardingDocumentFactory::class)]
final class OnboardingDocument extends Model
{
    /** @use HasFactory<OnboardingDocumentFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'required' => 'boolean',
            'position' => 'integer',
            'status' => DocumentStatus::class,
            'bytes' => 'integer',
            'uploaded_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'rejection_reason' => RejectionReason::class,
            'read_curp' => 'encrypted',
        ];
    }
}
