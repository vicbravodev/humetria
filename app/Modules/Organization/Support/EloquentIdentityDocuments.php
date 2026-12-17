<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Organization\Data\IdentityOutcome;
use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Models\Employee;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class EloquentIdentityDocuments implements IdentityDocuments
{
    public function record(string $employeeId, IdentityDocumentsData $data): IdentityOutcome
    {
        $documents = array_filter([
            'curp' => $data->curp === null ? null : mb_strtoupper(trim($data->curp)),
            'rfc' => $data->rfc === null ? null : mb_strtoupper(trim($data->rfc)),
            'nss' => $data->nss === null ? null : preg_replace('/[\s.\-]/', '', $data->nss) ?? '',
        ], fn (?string $value): bool => $value !== null);

        if ($documents === []) {
            return new IdentityOutcome('saved', null);
        }

        $employee = Str::isUuid($employeeId) ? Employee::query()->find($employeeId) : null;

        if ($employee === null) {
            return new IdentityOutcome('invalid', null);
        }

        foreach ($documents as $field => $value) {
            if (! self::valid($field, $value)) {
                return new IdentityOutcome('invalid', $field);
            }
        }

        $key = config()->string('app.key');

        foreach ($documents as $field => $value) {
            $employee->{$field} = $value;
            $employee->{"{$field}_hash"} = hash_hmac('sha256', $value, $key);
        }

        $gender = isset($documents['curp']) ? MexicanIds::genderFromCurp($documents['curp']) : null;
        $fillsGender = $employee->gender === null && $gender !== null;

        if ($fillsGender) {
            $employee->gender = Gender::from($gender);
        }

        try {
            DB::transaction(fn (): bool => $employee->save());
        } catch (UniqueConstraintViolationException $duplicate) {
            foreach (array_keys($documents) as $field) {
                if (str_contains($duplicate->getMessage(), "employees_tenant_{$field}_hash_unique")) {
                    return new IdentityOutcome('duplicate', $field);
                }
            }

            throw $duplicate;
        }

        Log::info('organization.identity_recorded', ['employee_id' => $employee->id, 'fields' => array_keys($documents), 'gender_filled' => $fillsGender]);

        return new IdentityOutcome('saved', null);
    }

    public function for(string $employeeId): ?IdentityDocumentsData
    {
        $employee = Str::isUuid($employeeId) ? Employee::query()->find($employeeId, ['id', 'curp', 'rfc', 'nss']) : null;

        return $employee === null ? null : new IdentityDocumentsData($employee->curp, $employee->rfc, $employee->nss);
    }

    public function curps(array $employeeIds): array
    {
        $ids = array_values(array_filter($employeeIds, Str::isUuid(...)));

        if ($ids === []) {
            return [];
        }

        $found = Employee::query()->whereIn('id', $ids)->whereNotNull('curp')->pluck('curp', 'id')->all();
        $curps = [];

        foreach ($ids as $id) {
            if (is_string($found[$id] ?? null)) {
                $curps[$id] = $found[$id];
            }
        }

        return $curps;
    }

    public function withoutCurp(array $employeeIds): array
    {
        $ids = array_values(array_filter($employeeIds, Str::isUuid(...)));

        if ($ids === []) {
            return [];
        }

        $missing = array_flip(array_filter(Employee::query()->whereIn('id', $ids)->whereNull('curp')->pluck('id')->all(), is_string(...)));

        return array_values(array_filter($ids, fn (string $id): bool => isset($missing[$id])));
    }

    public function curpIn(string $text): ?string
    {
        preg_match_all('/(?<![A-Z\d])[A-Z\d]{18}(?![A-Z\d])/', mb_strtoupper($text), $found);
        $curps = array_values(array_unique(array_filter($found[0], MexicanIds::validCurp(...))));

        return count($curps) === 1 ? $curps[0] : null;
    }

    private static function valid(string $field, string $value): bool
    {
        return match ($field) {
            'curp' => MexicanIds::validCurp($value),
            'rfc' => MexicanIds::validRfc($value),
            default => MexicanIds::validNss($value),
        };
    }
}
