<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

use App\Modules\Organization\Enums\SignupMatch;
use App\Modules\Organization\Enums\SignupRequestStatus;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\SignupRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Str;

/**
 * Finds, in the current company, what a request that arrives may repeat. First a request that still waits with the same
 * email or mobile (the person sent it twice): `repeated`. Then someone of the company, active or deactivated, with that
 * email: `exists`. Then someone with that mobile, or with that very name in the same center (accents, case and spaces
 * aside): `possible`. Among people, the active one counts first, then the one registered first. Two identical requests
 * that arrive at the same instant may both look clean: RH still sees both, side by side.
 */
final readonly class SignupDuplicates
{
    public function find(string $name, string $workCenterId, ?string $email, ?string $mobile): SignupDuplicate
    {
        if ($this->waiting($email, $mobile)) {
            return new SignupDuplicate(SignupMatch::Repeated);
        }

        $byEmail = $email === null ? null : $this->person(fn (Builder $people): Builder => $people->where('email', $email));

        if ($byEmail !== null) {
            return new SignupDuplicate(SignupMatch::Exists, $byEmail);
        }

        $maybe = ($mobile === null ? null : $this->person(fn (Builder $people): Builder => $people->where('mobile', $mobile)))
            ?? $this->person(fn (Builder $people): Builder => $people
                ->where('work_center_id', $workCenterId)
                ->where(new Expression("lower(unaccent(btrim(regexp_replace(name, '[[:space:]]+', ' ', 'g'))))"), self::normalized($name)));

        return $maybe === null ? new SignupDuplicate : new SignupDuplicate(SignupMatch::Possible, $maybe);
    }

    private function waiting(?string $email, ?string $mobile): bool
    {
        if ($email === null && $mobile === null) {
            return false;
        }

        return SignupRequest::query()
            ->where('status', SignupRequestStatus::Pending)
            ->where(function (Builder $same) use ($email, $mobile): void {
                if ($email !== null) {
                    $same->orWhere('email', $email);
                }

                if ($mobile !== null) {
                    $same->orWhere('mobile', $mobile);
                }
            })
            ->exists();
    }

    /** @param  callable(Builder<Employee>): Builder<Employee>  $matching */
    private function person(callable $matching): ?string
    {
        $id = $matching(Employee::query())
            ->orderByRaw('deactivated_at is not null')
            ->orderBy('created_at')
            ->orderBy('id')
            ->value('id');

        return is_string($id) ? $id : null;
    }

    private static function normalized(string $name): string
    {
        return Str::lower(Str::ascii(Str::squish($name)));
    }
}
