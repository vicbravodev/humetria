<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\Catalog;
use Illuminate\Support\Facades\Log;

/** A rejection reason or a source stops being offered; the applications that used it keep it. */
final readonly class ArchiveCatalogEntry
{
    public function handle(Catalog $catalog, string $entryId): void
    {
        $entry = $catalog->query()->findOrFail($entryId);

        if ($entry->archived_at === null) {
            $entry->update(['archived_at' => now()]);
            Log::info('recruitment.catalog_entry_archived', ['catalog' => $catalog->value, 'entry_id' => $entry->id]);
        }
    }
}
