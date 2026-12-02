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
 * A person who applies, once per email in the company however many vacancies they apply to; a public application that came
 * with a known email is another one, a possible duplicate, until RH merges it. Never their age, sex, marital status, photo
 * or health.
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
 * @property bool $possible_duplicate a public application that came with the email of a candidate the company already had (I2): RH merges it
 * @property CarbonImmutable|null $employment_ended_at the start of the day the person the company hired left it; null while they work there
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'name', 'email', 'mobile', 'linkedin_url', 'employee_id', 'blocked_at', 'retention_starts_at', 'employment_ended_at', 'possible_duplicate'])]
#[UseFactory(CandidateFactory::class)]
final class Candidate extends Model
{
    /** @use HasFactory<CandidateFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids, SearchesText;

    /**
     * The candidates the company's retention runs on (design §6.9): everyone but whoever is still in a process, and whom it
     * hired while they still work here (their application stays tied to their employee). Once a hired person leaves, the
     * retention runs from that day (employment_ended_at, I4). Neither is blocked nor erased by it (Support\Retention).
     *
     * @return Builder<self>
     */
    public static function subjectToRetention(): Builder
    {
        return self::query()
            ->whereNotExists(fn (QueryBuilder $kept) => $kept->from('applications')
                ->whereColumn('applications.candidate_id', 'candidates.id')->where('applications.disposition', Disposition::Active->value))
            ->where(fn (Builder $query) => $query->whereNotNull('employment_ended_at')->orWhereNotExists(fn (QueryBuilder $hired) => $hired->from('applications')
                ->whereColumn('applications.candidate_id', 'candidates.id')->where('applications.disposition', Disposition::Hired->value)));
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
     * Whether a notice may reach this person by WhatsApp (C-06): a valid consent for the number of this ficha (it is taken back when
     * the number changes), and not blocked. Asked when the notice is sent and again when its message runs.
     */
    public function reachableByWhatsApp(): bool
    {
        return $this->blocked_at === null && $this->mobile !== null
            && CandidateConsent::query()->where('candidate_id', $this->id)->where('purpose', ConsentPurpose::WhatsApp)->whereNull('revoked_at')->exists();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'blocked_at' => 'immutable_datetime',
            'retention_starts_at' => 'immutable_datetime',
            'employment_ended_at' => 'immutable_datetime',
            'possible_duplicate' => 'boolean',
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
