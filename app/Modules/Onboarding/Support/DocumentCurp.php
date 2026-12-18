<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Support;

use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Organization\Contracts\IdentityDocuments;
use Smalot\PdfParser\Parser;
use SplFileInfo;
use Throwable;

/**
 * The CURP of a file's «CURP» document (Disposiciones de la STPS, Cuarta III), read from its PDF when the person hands it
 * in: only a PDF with text, as RENAPO's site gives it, never a photo and never by AI. What RH sees of it next to the CURP
 * on file, and what «Mi ingreso» writes for the person. Nothing is recorded on its own: RH or the person saves it.
 */
final readonly class DocumentCurp
{
    public function __construct(private IdentityDocuments $identity) {}

    /** The «CURP» document is the one whose name says CURP, as the catalog calls it or as the company renamed it. */
    public static function isCurpDocument(string $name): bool
    {
        return preg_match('/(?<!\p{L})curp(?!\p{L})/iu', $name) === 1;
    }

    /** The CURP the file handed in as `$documentName` carries; null for another document, a photo, or a PDF without one. */
    public function read(SplFileInfo $file, string $mime, string $documentName): ?string
    {
        if ($mime !== 'application/pdf' || ! self::isCurpDocument($documentName)) {
            return null;
        }

        try {
            $text = (new Parser)->parseFile($file->getRealPath() ?: '')->getText();
        } catch (Throwable) {
            return null;
        }

        return $this->identity->curpIn($text);
    }

    /**
     * For whoever reviews the documents: what the PDF of the file's «CURP» document says, handed in and not sent back,
     * next to the CURP on file. `new`: the person has none; `matches`; `differs`, with the one on file; `photo` and
     * `unread` (a PDF without one): nothing read. Null without such a document in hand.
     *
     * @return array{documentId: string, state: 'new'|'matches'|'differs'|'photo'|'unread', curp: string|null, recorded: string|null}|null
     */
    public function reading(OnboardingFile $file): ?array
    {
        $document = $this->documentOf($file->id);

        if ($document === null) {
            return null;
        }

        $read = $document->read_curp;
        $recorded = $read === null ? null : $this->identity->for($file->employee_id)?->curp;
        $state = match (true) {
            $read !== null => match ($recorded) {
                null => 'new',
                $read => 'matches',
                default => 'differs',
            },
            $document->mime === 'application/pdf' => 'unread',
            default => 'photo',
        };

        return ['documentId' => $document->id, 'state' => $state, 'curp' => $read, 'recorded' => $state === 'differs' ? $recorded : null];
    }

    /** For «Mi ingreso»: the CURP read from the document the person handed in, while they have none on file. */
    public function forPerson(string $fileId, ?string $recorded): ?string
    {
        return $recorded === null ? $this->documentOf($fileId)?->read_curp : null;
    }

    /** The file's first «CURP» document with a file in hand that RH did not send back. */
    private function documentOf(string $fileId): ?OnboardingDocument
    {
        return OnboardingDocument::query()->where('onboarding_file_id', $fileId)->whereIn('status', [DocumentStatus::Uploaded, DocumentStatus::Accepted])
            ->orderBy('position')->orderBy('id')->get(['id', 'name', 'mime', 'read_curp'])
            ->first(fn (OnboardingDocument $document): bool => self::isCurpDocument($document->name));
    }
}
