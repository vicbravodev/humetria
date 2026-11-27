<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\CandidateFileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A file of a candidate: a CV, an attachment or an offer letter. A new one never overwrites another: the current CV is
 * the latest. The text read from it is encrypted.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $candidate_id
 * @property string|null $application_id
 * @property string $kind
 * @property string $path
 * @property string $mime
 * @property int $bytes
 * @property string $original_name
 * @property string|null $extracted_text
 * @property string $text_status
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'candidate_id', 'application_id', 'kind', 'path', 'mime', 'bytes', 'original_name', 'extracted_text', 'text_status'])]
#[UseFactory(CandidateFileFactory::class)]
final class CandidateFile extends Model
{
    /** @use HasFactory<CandidateFileFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bytes' => 'integer',
            'extracted_text' => 'encrypted',
        ];
    }
}
