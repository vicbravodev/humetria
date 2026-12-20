<?php

declare(strict_types=1);

namespace App\Modules\Organization\Data;

/**
 * What an import would do: the rows it would write, or the problems of each row. All or nothing: with a single
 * problem, nothing is written.
 */
final readonly class EmployeeImportPlan
{
    /**
     * @param  list<EmployeeImportRow>  $rows
     * @param  list<array{row: int, messages: list<string>}>  $errors  `row` as the spreadsheet numbers it (the header is 1).
     */
    public function __construct(
        public int $total,
        public array $rows,
        public array $errors,
    ) {}

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    public function created(): int
    {
        return count(array_filter($this->rows, fn (EmployeeImportRow $row): bool => $row->existingId === null));
    }

    public function updated(): int
    {
        return count($this->rows) - $this->created();
    }

    /**
     * @return list<array{row: int, name: string, changes: list<array{label: string, before: string, after: string}>}>
     */
    private function changes(): array
    {
        $changes = [];

        foreach ($this->rows as $index => $row) {
            if ($row->changes !== []) {
                $changes[] = ['row' => $index + 2, 'name' => $row->data->name ?? $row->data->employeeNumber ?? '', 'changes' => $row->changes];
            }
        }

        return array_slice($changes, 0, 100);
    }

    /**
     * Who of `$ids` the plan updates while they are dados de baja: the ones HR may bring back with the file. An id the
     * plan does not update, or of someone active, is left out, so the request never picks someone the file does not name.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    public function reactivating(array $ids): array
    {
        $inactive = array_column($this->inactive(), 'id');

        return array_values(array_intersect($inactive, $ids));
    }

    /**
     * The people dados de baja the file updates, to bring back with it if HR chooses.
     *
     * @return list<array{row: int, id: string, name: string}>
     */
    private function inactive(): array
    {
        $inactive = [];

        foreach ($this->rows as $index => $row) {
            if ($row->inactive && $row->existingId !== null) {
                $inactive[] = ['row' => $index + 2, 'id' => $row->existingId, 'name' => $row->data->name ?? $row->data->employeeNumber ?? ''];
            }
        }

        return $inactive;
    }

    /**
     * @return list<array{row: int, messages: list<string>}>
     */
    private function warnings(): array
    {
        $warnings = [];

        foreach ($this->rows as $index => $row) {
            if ($row->warnings !== []) {
                $warnings[] = ['row' => $index + 2, 'messages' => $row->warnings];
            }
        }

        return array_slice($warnings, 0, 100);
    }

    /**
     * How many people the file gives a CURP they lacked, and how many it gives one in place of theirs.
     *
     * @return array{added: int, replaced: int}
     */
    private function curps(): array
    {
        $changes = array_count_values(array_filter(array_map(fn (EmployeeImportRow $row): ?string => $row->curpChange, $this->rows), is_string(...)));

        return ['added' => $changes['added'] ?? 0, 'replaced' => $changes['replaced'] ?? 0];
    }

    /**
     * @return array{curp?: array{added: int, replaced: int}, inactive?: list<array{row: int, id: string, name: string}>, warnings?: list<array{row: int, messages: list<string>}>, changes?: list<array{row: int, name: string, changes: list<array{label: string, before: string, after: string}>}>, status: string, rows: int, created: int, updated: int, errors: list<array{row: int, messages: list<string>}>}
     */
    public function summary(): array
    {
        // Who is updated and what changes in them (the first hundred, as with the errors); no key when nobody changes.
        $changes = $this->isValid() ? $this->changes() : [];

        $warnings = $this->isValid() ? $this->warnings() : [];
        // Every one of them: HR picks there whom to bring back, and the import updates them all the same.
        $inactive = $this->isValid() ? $this->inactive() : [];
        // Counts only: the CURP itself never travels to the page.
        $curps = $this->curps();

        return [
            ...($this->isValid() && $curps !== ['added' => 0, 'replaced' => 0] ? ['curp' => $curps] : []),
            ...($inactive === [] ? [] : ['inactive' => $inactive]),
            ...($changes === [] ? [] : ['changes' => $changes]),
            ...($warnings === [] ? [] : ['warnings' => $warnings]),
            'status' => $this->isValid() ? 'ready' : 'invalid',
            'rows' => $this->total,
            'created' => $this->isValid() ? $this->created() : 0,
            'updated' => $this->isValid() ? $this->updated() : 0,
            // The first hundred are enough to fix a file: the rest usually repeat the same mistake.
            'errors' => array_slice($this->errors, 0, 100),
        ];
    }
}
