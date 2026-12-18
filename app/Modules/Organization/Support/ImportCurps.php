<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

/**
 * The «curp» column of an employees file (Disposiciones de la STPS, Cuarta III), row by row: whether its CURP is one,
 * appears earlier in the file or is already another person's of the company, and what it does to the person's own: adds
 * it, replaces a different one, or nothing. An empty cell leaves the one on file.
 */
final class ImportCurps
{
    /** @var array<string, string> the person who has each CURP, by its hash */
    private array $owners = [];

    /** @var array<string, string> the hash of each person's CURP, by their id */
    private array $hashes = [];

    /** @var array<string, int> the spreadsheet row where each CURP first appears, by its hash */
    private array $seen = [];

    public function __construct(private readonly string $key) {}

    /** What the company has: a person and the hash of their CURP, if any. */
    public function know(string $employeeId, ?string $hash): void
    {
        if ($hash !== null) {
            $this->owners[$hash] = $employeeId;
            $this->hashes[$employeeId] = $hash;
        }
    }

    /**
     * @return array{curp: string|null, change: 'added'|'replaced'|null, messages: list<string>}
     */
    public function check(string $cell, ?string $existingId, int $line): array
    {
        $curp = mb_strtoupper(trim($cell));

        if ($curp === '') {
            return ['curp' => null, 'change' => null, 'messages' => []];
        }

        if (! MexicanIds::validCurp($curp)) {
            return ['curp' => null, 'change' => null, 'messages' => ['La CURP no tiene un formato válido.']];
        }

        $hash = hash_hmac('sha256', $curp, $this->key);
        $first = $this->seen[$hash] ??= $line;
        $owner = $this->owners[$hash] ?? null;
        $message = match (true) {
            $first !== $line => "La CURP se repite en la fila {$first}.",
            $owner !== null && $owner !== $existingId => 'Esa CURP ya es de otra persona de tu empresa.',
            default => null,
        };

        if ($message !== null) {
            return ['curp' => null, 'change' => null, 'messages' => [$message]];
        }

        $before = $existingId === null ? null : ($this->hashes[$existingId] ?? null);

        return ['curp' => $curp, 'change' => match ($before) {
            null => 'added',
            $hash => null,
            default => 'replaced',
        }, 'messages' => []];
    }
}
