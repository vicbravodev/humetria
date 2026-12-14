<?php

declare(strict_types=1);

namespace App\Modules\Organization\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Concerns\SearchesText;
use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Enums\SignupMatch;
use App\Modules\Organization\Enums\SignupRequestStatus;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\SignupRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a person sent from a signup link to be registered: their name, gender and contact, and what they said of their job.
 * It waits for RH, who approves it (the person becomes an employee) or rejects it. A request is never overwritten: what it
 * may repeat is found when it arrives. Deleted 30 days after RH decides it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $signup_link_id
 * @property string $work_center_id
 * @property string $name
 * @property Gender $gender
 * @property string|null $email lowercase
 * @property string|null $mobile E.164
 * @property string|null $job_title
 * @property string|null $area_name what the person wrote, when the link names no area
 * @property SignupRequestStatus $status
 * @property SignupMatch|null $duplicate_match
 * @property string|null $matched_employee_id
 * @property int $notice_version the privacy notice the person accepted
 * @property int|null $decided_by_user_id
 * @property CarbonImmutable|null $decided_at
 * @property string|null $employee_id the person approved, once they are an employee
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'signup_link_id', 'work_center_id', 'name', 'gender', 'email', 'mobile', 'job_title', 'area_name', 'status', 'duplicate_match', 'matched_employee_id', 'notice_version', 'decided_by_user_id', 'decided_at', 'employee_id'])] // @pest-mutate-ignore: RemoveArrayItem
#[UseFactory(SignupRequestFactory::class)]
final class SignupRequest extends Model
{
    /** @use HasFactory<SignupRequestFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids, SearchesText;

    /**
     * What RH has to review: requests that wait, but for one sent twice, which waits apart (Repetidas).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function awaitingReview(Builder $query): void
    {
        self::keepAwaitingReview($query);
    }

    /**
     * The same as the scope, for a query the scope does not reach, such as the count of a link's requests.
     *
     * @param  Builder<self>  $query
     */
    public static function keepAwaitingReview(Builder $query): void
    {
        $query->where('signup_requests.status', SignupRequestStatus::Pending->value)
            ->where(fn (Builder $kept): Builder => $kept
                ->whereNull('signup_requests.duplicate_match')
                ->orWhere('signup_requests.duplicate_match', '<>', SignupMatch::Repeated->value));
    }

    /** @return BelongsTo<Employee, $this> */
    public function matchedEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'matched_employee_id');
    }

    /** @return BelongsTo<SignupLink, $this> */
    public function link(): BelongsTo
    {
        return $this->belongsTo(SignupLink::class, 'signup_link_id');
    }

    /**
     * Whether RH may approve it with others, without opening it: it waits, repeats nobody, and its link and the person
     * already say the area and the job. Needs `link.area` loaded.
     */
    public function batchable(): bool
    {
        return $this->status === SignupRequestStatus::Pending && $this->duplicate_match === null && $this->link?->area !== null && $this->job_title !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'status' => SignupRequestStatus::class,
            'duplicate_match' => SignupMatch::class,
            'notice_version' => 'integer',
            'decided_at' => 'immutable_datetime',
        ];
    }
}
