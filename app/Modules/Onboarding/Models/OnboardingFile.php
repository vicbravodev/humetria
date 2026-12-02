<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Onboarding\Enums\FileStatus;
use Carbon\CarbonImmutable;
use Database\Factories\Onboarding\OnboardingFileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The onboarding of a person: the documents they hand in and RH reviews. One in progress per person at a time.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property FileStatus $status
 * @property int|null $opened_by_user_id
 * @property CarbonImmutable|null $completed_at
 * @property int $documents_reminders
 * @property CarbonImmutable|null $documents_reminded_at
 * @property CarbonImmutable|null $first_day_reminded_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'employee_id', 'status', 'opened_by_user_id', 'completed_at', 'documents_reminders', 'documents_reminded_at', 'first_day_reminded_at'])]
#[UseFactory(OnboardingFileFactory::class)]
final class OnboardingFile extends Model
{
    /** @use HasFactory<OnboardingFileFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * The files in progress: neither complete nor cancelled.
     *
     * @return Builder<self>
     */
    public static function inProgress(): Builder
    {
        return self::query()->whereIn('status', FileStatus::OPEN);
    }

    /** @return HasMany<OnboardingDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(OnboardingDocument::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => FileStatus::class,
            'completed_at' => 'immutable_datetime',
            'documents_reminders' => 'integer',
            'documents_reminded_at' => 'immutable_datetime',
            'first_day_reminded_at' => 'immutable_datetime',
        ];
    }
}
