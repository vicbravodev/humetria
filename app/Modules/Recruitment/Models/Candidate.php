<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Concerns\SearchesText;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Enums\Disposition;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\CandidateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * A person who applies, once per email in the company however many vacancies they apply to. Never their age, sex,
 * marital status, photo or health.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string|null $email null only for a person of the company who has none (design §5.1)
 * @property string|null $mobile
 * @property string|null $linkedin_url
 * @property string|null $employee_id
 * @property CarbonImmutable|null $blocked_at
 * @property CarbonImmutable|null $retention_starts_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'name', 'email', 'mobile', 'linkedin_url', 'employee_id', 'blocked_at', 'retention_starts_at'])]
#[UseFactory(CandidateFactory::class)]
final class Candidate extends Model
{
    /** @use HasFactory<CandidateFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids, SearchesText;

    /**
     * The candidates the company's retention runs on (design §6.9): everyone but whom it hired, whose application stays tied
     * to their employee for as long as they work here, and whoever is still in a process. Neither is blocked nor erased by it
     * (Support\Retention).
     *
     * @return Builder<self>
     */
    public static function subjectToRetention(): Builder
    {
        return self::query()->whereNotExists(fn (QueryBuilder $kept) => $kept->from('applications')
            ->whereColumn('applications.candidate_id', 'candidates.id')->whereIn('applications.disposition', [Disposition::Hired->value, Disposition::Active->value]));
    }

    /**
     * Whether the person opposed the review of their CV with AI (LFPDPPP 26 fr. II): their latest notice of the AI is
     * revoked, from the application's form or from their personal link. No AI assessment runs for them.
     */
    public function opposesAi(): bool
    {
        $latest = CandidateConsent::query()->where('candidate_id', $this->id)->where('purpose', ConsentPurpose::AiAssessmentNotice)
            ->orderByDesc('given_at')->orderByDesc('created_at')->first();

        return $latest?->revoked_at !== null;
    }

    /**
     * Whether an AI may assess this person's CV (LFPDPPP 26 fr. II, design §6.7): only once the notice of the AI reached them
     * (their latest notice row) and they did not oppose. Someone RH added by hand has no notice row until the email with the
     * privacy notice leaves, so no AI runs on them before that. Task 22 asks this before every assessment.
     */
    public function aiAllowed(): bool
    {
        $latest = CandidateConsent::query()->where('candidate_id', $this->id)->where('purpose', ConsentPurpose::AiAssessmentNotice)
            ->orderByDesc('given_at')->orderByDesc('created_at')->first();

        return $latest !== null && $latest->revoked_at === null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'blocked_at' => 'immutable_datetime',
            'retention_starts_at' => 'immutable_datetime',
        ];
    }

    /**
     * Stored lowercased: the unique index of the company compares lower(email), and the lookups read it as stored.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => $value === null ? null : mb_strtolower(trim($value)));
    }
}
