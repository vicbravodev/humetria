<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;

/**
 * A module that hands documents to be signed, for the tests: one policy, asked of one person (or of anyone), whose text
 * writes in the answer it is given. Each field can be bent to see the signature refuse a document that changed in between
 * or a module that no longer takes the acknowledgement.
 */
final class FakeSignableSource implements SignableSource
{
    public const string KIND = 'test.policy';

    public string $text = 'Recibí la política de prevención de riesgos psicosociales y la leí completa.';

    public bool $withStroke = true;

    /** What `signed` answers: false is a document no longer in force. */
    public bool $accepts = true;

    /** Where the module confirms reading without a signature; null when the document requires one (a contract). */
    public ?string $unsignedUrl = null;

    /** The only person the document is asked of; null for anyone. */
    public ?string $askedOf = null;

    /** @var list<string> the references waiting for the signer's signature (`pendingFor`) */
    public array $pending = [];

    /** @var list<string> the references signed only from the person's own pages, never on the center's tablet */
    public array $offTablet = [];

    /** @var list<array{string, string}> the reference and acta id of each acknowledgement recorded */
    public array $acknowledged = [];

    /** @var list<string> the references whose actas an account other than the signer may not print */
    public array $unprintable = [];

    /** @var list<array{0: string, 1: int}> the reference and account of each print of someone else's acta */
    public array $printAskedOf = [];

    public function kinds(): array
    {
        return [self::KIND];
    }

    public function find(string $kind, string $reference, Signer $signer, array $answer = []): ?SignableDocument
    {
        if ($kind !== self::KIND || ($this->askedOf !== null && $signer->employeeId !== $this->askedOf)) {
            return null;
        }

        $text = $answer === [] ? $this->text : $this->text."\nRespuesta: ".json_encode($answer, JSON_THROW_ON_ERROR);

        return new SignableDocument(self::KIND, $reference, 'Política de prevención', $text, null, $this->withStroke, ! in_array($reference, $this->offTablet, true), $this->unsignedUrl, '/me', $answer);
    }

    public function signed(SignableDocument $document, Signer $signer, string $signatureId): bool
    {
        $this->acknowledged[] = [$document->reference, $signatureId];

        return $this->accepts;
    }

    public function pendingFor(Signer $signer): array
    {
        return array_values(array_filter(array_map(fn (string $reference): ?SignableDocument => $this->find(self::KIND, $reference, $signer), $this->pending)));
    }

    public function pendingCount(): int
    {
        return 0;
    }

    public function ability(): string
    {
        return 'manage-disclosure';
    }

    public function mayPrint(string $kind, string $reference, int $userId): bool
    {
        $this->printAskedOf[] = [$reference, $userId];

        return ! in_array($reference, $this->unprintable, true);
    }
}
