<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Concerns\SearchesText;
use Carbon\CarbonImmutable;
use Database\Factories\Onboarding\DocumentRequirementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A document the company asks of every new person (INE, CURP, NSS…), required or optional. Archived, a new file no longer
 * asks for it; the files that already did keep it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property bool $required
 * @property int $position
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'name', 'required', 'position', 'archived_at'])]
#[UseFactory(DocumentRequirementFactory::class)]
final class DocumentRequirement extends Model
{
    /** @use HasFactory<DocumentRequirementFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids, SearchesText;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'required' => 'boolean',
            'position' => 'integer',
            'archived_at' => 'immutable_datetime',
        ];
    }
}
