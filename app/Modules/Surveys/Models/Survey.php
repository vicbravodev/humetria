<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Surveys\Enums\SurveyMode;
use Carbon\CarbonImmutable;
use Database\Factories\Surveys\SurveyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A custom survey of the company: its mode, which never changes once an application of it launched, the member who made
 * it (null once they left), the members it is shared with, its versions and the times it was applied.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property SurveyMode $mode
 * @property int|null $owner_user_id
 * @property CarbonImmutable|null $mode_locked_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Table('surveys')]
#[Fillable(['tenant_id', 'name', 'mode', 'owner_user_id', 'mode_locked_at'])] // @pest-mutate-ignore: RemoveArrayItem
#[UseFactory(SurveyFactory::class)]
final class Survey extends Model
{
    /** @use HasFactory<SurveyFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    public function isModeLocked(): bool
    {
        return $this->mode_locked_at !== null;
    }

    /**
     * @return HasMany<SurveyVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(SurveyVersion::class);
    }

    /**
     * @return HasMany<SurveyShare, $this>
     */
    public function shares(): HasMany
    {
        return $this->hasMany(SurveyShare::class);
    }

    /**
     * @return HasMany<Application, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['mode' => SurveyMode::class, 'owner_user_id' => 'integer', 'mode_locked_at' => 'immutable_datetime'];
    }
}
