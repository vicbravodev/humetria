<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\Catalog;
use App\Modules\Recruitment\Models\Source;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** A rejection reason or a source stops being offered; the applications that used it keep it. A source of the platform stays. */
final readonly class ArchiveCatalogEntry
{
    /**
     * @throws ValidationException for a source the platform records on its own.
     */
    public function handle(Catalog $catalog, string $entryId): void
    {
        $entry = $catalog->query()->findOrFail($entryId);

        if ($entry instanceof Source && $entry->system_key !== null) {
            throw ValidationException::withMessages(['name' => "«{$entry->name}» la usa Humetría para registrar de dónde llega cada postulación: no se archiva."]);
        }

        if ($entry->archived_at === null) {
            $entry->update(['archived_at' => now()]);
            Log::info('recruitment.catalog_entry_archived', ['catalog' => $catalog->value, 'entry_id' => $entry->id]);
        }
    }
}
