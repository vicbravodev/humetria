<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Contracts\ReadBehindProof;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Models\Signature;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * What the signing pages of the portal and the panel share: the module that hands out a kind, the document it asks of the
 * signer, the signatures begun in this session (a pending is completed only on the document and by the signer it was begun
 * for), and the acta a page shows once signed.
 */
final class SignPages
{
    /** A kind carries its module's prefix (`telework.document`), in a path or in a query alike. */
    public const string KIND = '[a-z][a-z_]*\\.[a-z][a-z_.]*';

    /** A reference is an id, a version or a date of that module. */
    public const string REFERENCE = '[A-Za-z0-9_-]{1,64}';

    /** The session's signatures begun and not yet completed: pending id => document and signer. */
    private const string PENDING = 'signatures.pending';

    /** The acta just recorded, for the page the signature goes back to. */
    private const string SIGNED = 'signatures.signed';

    /** A session keeps the last few signatures begun (two tabs, a retry); the oldest is forgotten first. */
    private const int KEPT = 5;

    /**
     * The module that hands out `$kind`; 404 when none does.
     *
     * @throws LogicException when two modules hand it out (a wiring error)
     */
    public static function source(string $kind): SignableSource
    {
        $sources = array_values(array_filter(
            iterator_to_array(app()->tagged(SignableSource::TAG), false),
            fn (mixed $source): bool => $source instanceof SignableSource && in_array($kind, $source->kinds(), true),
        ));

        if (count($sources) > 1) {
            throw new LogicException("Two modules hand out the kind {$kind}.");
        }

        $source = $sources[0] ?? null;

        return $source instanceof SignableSource ? $source : abort(404);
    }

    /** Whether the module that hands out `$kind` opens its own page only behind a recent proof (an unknown kind does not). */
    public static function behindProof(string $kind): bool
    {
        foreach (app()->tagged(SignableSource::TAG) as $source) {
            if ($source instanceof ReadBehindProof && $source instanceof SignableSource && in_array($kind, $source->kinds(), true)) {
                return true;
            }
        }

        return false;
    }

    /** Whether the page of `$kind` and `$reference` is the one the person's signature of it just landed on (its flashed acta). */
    public static function justSigned(string $kind, string $reference, string $employeeId): bool
    {
        $flashed = session(self::SIGNED);

        return is_array($flashed) && is_string($flashed['id'] ?? null) && Signature::query()->whereKey($flashed['id'])
            ->where('kind', $kind)->where('reference', $reference)->where('signer_employee_id', $employeeId)->exists();
    }

    /**
     * Every document waiting for `$signer`'s signature, of every module: each one only from the module that hands out its kind.
     *
     * @return list<SignableDocument>
     *
     * @throws LogicException when two modules hand out a kind (a wiring error)
     */
    public static function waitingFor(Signer $signer): array
    {
        $documents = [];

        foreach (app()->tagged(SignableSource::TAG) as $source) {
            if (! $source instanceof SignableSource) {
                continue;
            }

            foreach ($source->pendingFor($signer) as $document) {
                if (in_array($document->kind, $source->kinds(), true) && self::source($document->kind)::class === $source::class) {
                    $documents[] = $document;
                }
            }
        }

        return $documents;
    }

    /**
     * The document `$signer` is asked to sign now, with their answer; null when it is not asked of them (or no longer).
     *
     * @param  array<string, scalar>  $answer
     */
    public static function find(string $kind, string $reference, Signer $signer, array $answer = []): ?SignableDocument
    {
        return self::source($kind)->find($kind, $reference, $signer, $answer);
    }

    /**
     * Completes the signature begun as `$pendingId`, which this session began for this document and signer (else 404): the
     * module acknowledges the document as it was frozen, never one rebuilt from the request. Signed, the answer says where to
     * go (`$showUrl`, which then shows the acta); refused, why: `unverified` (422) or `changed` (409).
     *
     * @param  array<mixed>  $credential
     *
     * @throws LogicException when two modules hand out the kind
     */
    public static function complete(DocumentSignatures $signatures, string $pendingId, array $credential, string $kind, string $reference, Signer $signer, string $showUrl): JsonResponse
    {
        abort_unless(self::claim($pendingId, $kind, $reference, $signer), 404);
        $source = self::source($kind);
        $returnUrl = null;
        $result = $signatures->complete($pendingId, $credential, function (string $id, SignableDocument $frozen) use ($source, $signer, &$returnUrl): bool {
            $returnUrl = $frozen->returnUrl;

            return $source->signed($frozen, $signer, $id);
        });

        if ($result->status === 'signed' && $result->signatureId !== null && is_string($returnUrl)) {
            session()->flash(self::SIGNED, ['id' => $result->signatureId, 'returnUrl' => $returnUrl]);

            return response()->json(['redirect' => $showUrl])->header('Cache-Control', 'no-store, private');
        }

        // Ids only: never the credential, the stroke nor the text.
        Log::warning('signatures.refused', ['kind' => $kind, 'status' => $result->status]);

        return response()->json(['reason' => $result->status], $result->status === 'changed' ? 409 : 422)->header('Cache-Control', 'no-store, private');
    }

    /** Keeps in the session that `$pendingId` was begun by `$signer` for this document. */
    public static function remember(string $pendingId, string $kind, string $reference, Signer $signer): void
    {
        $pending = self::pending();
        $pending[$pendingId] = self::key($kind, $reference, $signer);

        session()->put(self::PENDING, array_slice($pending, -self::KEPT, null, true));
    }

    /** Whether `$pendingId` was begun in this session by `$signer` for this document; it is forgotten either way. */
    public static function claim(string $pendingId, string $kind, string $reference, Signer $signer): bool
    {
        $pending = self::pending();
        $begun = $pending[$pendingId] ?? null;
        unset($pending[$pendingId]);
        session()->put(self::PENDING, $pending);

        return $begun !== null && hash_equals($begun, self::key($kind, $reference, $signer));
    }

    /**
     * The acta `$signer` has of this document: the one just recorded (with where its document goes back to), or else the
     * latest one; null when there is none.
     *
     * @return array{acta: Signature, returnUrl: string|null}|null
     */
    public static function signed(string $kind, string $reference, Signer $signer): ?array
    {
        $flashed = session(self::SIGNED);
        $query = Signature::query()->where('kind', $kind)->where('reference', $reference)
            ->where($signer->userId === null ? 'signer_employee_id' : 'signer_user_id', $signer->userId ?? $signer->employeeId);

        if (is_array($flashed) && is_string($flashed['id'] ?? null) && is_string($flashed['returnUrl'] ?? null)) {
            $acta = (clone $query)->whereKey($flashed['id'])->first();

            if ($acta !== null) {
                return ['acta' => $acta, 'returnUrl' => $flashed['returnUrl']];
            }
        }

        $acta = $query->latest('signed_at')->first();

        return $acta === null ? null : ['acta' => $acta, 'returnUrl' => null];
    }

    /**
     * What a signing page shows: the acta just recorded; otherwise the document while it is asked of `$signer`; or else the
     * last acta they signed of it (a 404 when there is neither). `$home` is where to go back when the document does not say.
     *
     * @param  Closure(string): string  $actaUrl  where the acta of an id is printed
     * @return array{document: array{title: string, text: string, fileSha256: string|null, withStroke: bool}|null, signed: array{signedAt: string, method: string, folio: string, actaUrl: string, returnUrl: string}|null, returnUrl: string}
     */
    public static function page(string $kind, string $reference, Signer $signer, Closure $actaUrl, string $home): array
    {
        $signed = self::signed($kind, $reference, $signer);
        $document = $signed !== null && $signed['returnUrl'] !== null ? null : self::find($kind, $reference, $signer);

        if ($document !== null) {
            return ['document' => self::documentProps($document), 'signed' => null, 'returnUrl' => $document->returnUrl];
        }

        $signed ?? abort(404);
        $returnUrl = $signed['returnUrl'] ?? $home;

        return ['document' => null, 'signed' => self::signedProps($signed['acta'], $actaUrl($signed['acta']->id), $returnUrl), 'returnUrl' => $returnUrl];
    }

    /**
     * What the page shows of a signed document: when, how, its folio, where to see the acta and where to go back.
     *
     * @return array{signedAt: string, method: string, folio: string, actaUrl: string, returnUrl: string}
     */
    public static function signedProps(Signature $acta, string $actaUrl, string $returnUrl): array
    {
        return [
            'signedAt' => $acta->signed_at->setTimezone(config()->string('app.display_timezone'))->isoFormat('D [de] MMMM [de] YYYY, HH:mm'),
            'method' => $acta->method->label(),
            'folio' => SignatureFolio::of($acta),
            'actaUrl' => $actaUrl,
            'returnUrl' => $returnUrl,
        ];
    }

    /**
     * What the page shows of the document to sign: its text in full, never anything of somebody else.
     *
     * @return array{title: string, text: string, fileSha256: string|null, withStroke: bool}
     */
    public static function documentProps(SignableDocument $document): array
    {
        return ['title' => $document->title, 'text' => $document->text, 'fileSha256' => $document->fileSha256, 'withStroke' => $document->withStroke];
    }

    /**
     * @return array<string, string>
     */
    private static function pending(): array
    {
        $pending = session(self::PENDING);

        return is_array($pending) ? array_filter($pending, fn (mixed $value, mixed $key): bool => is_string($key) && is_string($value), ARRAY_FILTER_USE_BOTH) : [];
    }

    private static function key(string $kind, string $reference, Signer $signer): string
    {
        return json_encode([$kind, $reference, $signer->employeeId, $signer->userId], JSON_THROW_ON_ERROR);
    }
}
