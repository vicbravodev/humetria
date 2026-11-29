<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\Catalog;
use App\Modules\Recruitment\Models\RejectionReason;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * A rejection reason or a source of the company: added at the end of its catalog (entries are never deleted, so the count is the next place), or renamed. Two entries of a catalog never
 * share a name, whatever its case, and the sources the platform records on its own keep theirs. The name is never logged.
 */
final readonly class SaveCatalogEntry
{
    public function __construct(private CurrentTenant $tenant) {}

    /**
     * @throws ValidationException
     */
    public function handle(Catalog $catalog, string $name, ?string $entryId = null): RejectionReason|Source
    {
        $entry = $entryId === null ? null : $catalog->query()->findOrFail($entryId);
        $name = trim($name);

        $error = match (true) { // @pest-mutate-ignore: TrueToFalse
            $entry instanceof Source && $entry->system_key !== null => "«{$entry->name}» la usa Humetría para registrar de dónde llega cada postulación: no se cambia.",
            $name === '' => 'Escribe el nombre.',
            mb_strlen($name) > 120 => 'El nombre no puede pasar de 120 caracteres.',
            $catalog->query()->whereRaw('lower(name) = lower(?)', [$name])->when($entry !== null, fn ($query) => $query->whereKeyNot($entry?->id))->exists() => "Ya existe «{$name}».",
            default => null,
        };

        if ($error !== null) {
            throw ValidationException::withMessages(['name' => $error]);
        }

        $saved = $entry === null
            ? $catalog->query()->create(['tenant_id' => $this->tenant->id(), 'name' => $name, 'position' => $catalog->query()->count()])
            : tap($entry)->update(['name' => $name]);
        Log::info('recruitment.catalog_entry_saved', ['catalog' => $catalog->value, 'entry_id' => $saved->id]);

        return $saved;
    }
}
