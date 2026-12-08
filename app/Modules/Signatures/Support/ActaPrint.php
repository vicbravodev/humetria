<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

use App\Actions\RecordAudit;
use App\Models\User;
use App\Modules\Signatures\Enums\EvidenceLevel;
use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Models\Signature;
use App\Support\PrintedDocument;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;

/**
 * The printed acta («Acta de firma»), from its frozen text: the document, the stroke (or that there was none), who signed and
 * when in Mexico's time, how and at what level, the hash and the folio. The sheet carries the company's brand of today (it is
 * not in the hash), the acta's own folio, not the printing's, and the QR of its public page. Every printing is audited.
 */
final readonly class ActaPrint
{
    public function __construct(private RecordAudit $audit, private PrintedDocument $document) {}

    public function view(Signature $acta, ?User $user): View
    {
        $entry = $this->audit->handle('signatures.printed', $acta, ['kind' => $acta->kind]);
        Log::info('signatures.printed', ['signature_id' => $acta->id, 'kind' => $acta->kind]);
        $folio = SignatureFolio::of($acta);
        // The letterhead names the kind; the title goes once, above the text signed (and in the running head of the pages after).
        $sheet = $this->document->sheet('ACT', $entry, DocumentKinds::label($acta->kind), $user);
        $verifyUrl = route('signatures.verify', $acta->verification_code);

        return view('signatures.acta-print', [
            'sheet' => [...$sheet, 'folio' => $folio, 'running' => PrintedDocument::cssText($sheet['company'].' · '.$acta->title.' · '.$folio)],
            'acta' => [
                'title' => $acta->title,
                'text' => self::text($acta),
                'fileSha256' => $acta->file_sha256,
                'lines' => self::lines($acta),
                'signerName' => $acta->signer_name,
                'signedAt' => $acta->signed_at->setTimezone(config()->string('app.display_timezone'))->isoFormat('D [de] MMMM [de] YYYY, HH:mm'),
                'method' => match ($acta->method) {
                    SignatureMethod::WorkerKey => 'Llave de acceso de la persona',
                    SignatureMethod::AppKey => 'Llave del teléfono de la persona, en la app de Humetría',
                    SignatureMethod::AccountKey => 'Llave de acceso de la cuenta',
                    SignatureMethod::Badge => 'Gafete y PIN en la tableta del centro',
                },
                'level' => ($acta->method->level() === EvidenceLevel::Strong ? 'Fuerte' : 'Media').' · '.$acta->method->label(),
                'hash' => $acta->manifest_sha256,
                'folio' => $folio,
                'verifyUrl' => $verifyUrl,
                'qr' => VerificationQr::dataUri($verifyUrl),
            ],
        ]);
    }

    /** The frozen text, or null when it can no longer be decrypted (the hash still stands for it). */
    private static function text(Signature $acta): ?string
    {
        try {
            $text = $acta->getAttribute('text');
        } catch (DecryptException) {
            return null;
        }

        return is_string($text) ? $text : null;
    }

    /**
     * The stroke as the points of each line for an SVG polyline in its 1000 × 400 box; null when it was signed without one.
     *
     * @return list<string>|null
     */
    private static function lines(Signature $acta): ?array
    {
        return $acta->stroke === null ? null : array_map(
            fn (array $line): string => implode(' ', array_map(fn (array $point): string => $point[0].','.$point[1], $line)),
            $acta->stroke['strokes'],
        );
    }
}
