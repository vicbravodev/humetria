<?php

declare(strict_types=1);

namespace App\Modules\Disclosure\Actions;

use App\Modules\Disclosure\Enums\DocumentStatus;
use App\Modules\Disclosure\Models\Document;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Undoes the discard of a draft, from the «Deshacer» of its notice: it comes back as it was. A draft already back does
 * nothing; one started after it is not overwritten.
 */
final readonly class RestoreDraft
{
    /**
     * @throws ModelNotFoundException when the draft does not exist, is published, is gone for good or is another company's.
     * @throws ValidationException when another draft of its kind was started since.
     */
    public function handle(string $documentId): Document
    {
        return DB::transaction(function () use ($documentId): Document {
            $draft = Document::query()->withTrashed()->whereKey($documentId)->where('status', DocumentStatus::Draft)->lockForUpdate()->firstOrFail();

            if (! $draft->trashed()) {
                return $draft;
            }

            if (Document::query()->where('kind', $draft->kind)->where('status', DocumentStatus::Draft)->exists()) {
                throw ValidationException::withMessages(['document' => 'Ya empezaste otro borrador: el descartado no puede volver.']);
            }

            $draft->restore();
            Log::info('disclosure.draft_restored', ['document_id' => $draft->id, 'kind' => $draft->kind->value]);

            return $draft;
        });
    }
}
