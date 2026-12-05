<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Data;

use InvalidArgumentException;

/**
 * Who signs: a person of the roster (by their key or badge) or an account (by its key). Exactly one of the two. A person's
 * id enters the manifest as written, so only its canonical form is taken: a lowercase UUID, with its dashes.
 */
final readonly class Signer
{
    /** A UUID in canonical form, the only one an id of the manifest may take. */
    public const string UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/';

    private function __construct(public ?string $employeeId, public ?int $userId) {}

    /**
     * @throws InvalidArgumentException when the id is not a canonical lowercase UUID
     */
    public static function person(string $employeeId): self
    {
        return new self(self::uuid($employeeId), null);
    }

    public static function account(int $userId): self
    {
        return new self(null, $userId);
    }

    /**
     * The id as given, when it is a canonical lowercase UUID.
     *
     * @throws InvalidArgumentException otherwise
     */
    public static function uuid(string $id): string
    {
        if (preg_match(self::UUID, $id) !== 1) {
            throw new InvalidArgumentException('An id of the manifest must be a canonical lowercase UUID.');
        }

        return $id;
    }
}
