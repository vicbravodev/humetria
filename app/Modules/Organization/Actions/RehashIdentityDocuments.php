<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * After APP_KEY rotates (the old one kept in APP_PREVIOUS_KEYS, so the documents still decrypt), the fingerprints of CURP, RFC
 * and NSS were made with the old key and the company's unique index no longer meets a new one: this recomputes them with the
 * current key, in every company. Only the fingerprints change; running it twice changes nothing, and one that collides
 * with another (a document given twice in a company after the rotation) leaves every fingerprint as it was.
 */
final class RehashIdentityDocuments
{
    private const array FIELDS = ['curp', 'rfc', 'nss'];

    public function handle(): int
    {
        // All or nothing: a duplicate halfway would leave some fingerprints of each key, and the unique index would meet neither.
        $employees = DB::transaction(fn (): int => $this->rehash(config()->string('app.key')));

        Log::info('organization.identity_rehashed', ['employees' => $employees]);

        return $employees;
    }

    private function rehash(string $key): int
    {
        $employees = 0;

        // Every company: an operator's command after a rotation, not a request inside one tenant.
        Employee::query()->withoutGlobalScopes()
            ->where(fn ($query) => $query->whereNotNull('curp')->orWhereNotNull('rfc')->orWhereNotNull('nss'))
            ->chunkById(500, function ($chunk) use ($key, &$employees): void {
                foreach ($chunk as $employee) {
                    $employees++;
                    $hashes = [];

                    foreach (self::FIELDS as $field) {
                        $value = $employee->{$field};
                        $hashes["{$field}_hash"] = is_string($value) ? hash_hmac('sha256', $value, $key) : null;
                    }

                    // Straight to the row: the person did not change, so neither does updated_at.
                    Employee::query()->withoutGlobalScopes()->whereKey($employee->id)->toBase()->update($hashes);
                }
            });

        return $employees;
    }
}
