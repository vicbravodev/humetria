<?php

declare(strict_types=1);

namespace App\Modules\Telework\Support;

use App\Modules\Signatures\Contracts\SignatureRecords;
use App\Modules\Telework\Enums\AckChannel;
use App\Modules\Telework\Models\Acknowledgement;

/**
 * How what people confirmed or answered in a center was signed, counted by level for its dossier (spec «Firma por documento»
 * §9): never who, nor an acta's text or stroke. Each acta is verified by its folio and QR, which is said only when there is one.
 */
final readonly class DossierSignatures
{
    public const string UNSIGNED = 'Confirmación sin firma';

    public const string PAPER = 'En papel';

    /** The level of an answer about equipment signed: only ever with the person's key, never at the tablet. */
    public const string KEY = 'Firmado con su llave';

    /** The strongest level first: the key, the tablet, then what has no acta. */
    private const array ORDER = [self::KEY, 'Firmado en la tableta', self::UNSIGNED, self::PAPER];

    public function __construct(private SignatureRecords $records) {}

    /**
     * The sentences of the center, one after the other; null while nobody confirmed anything there.
     *
     * @param  list<Acknowledgement>  $acknowledgements  the confirmations given of the versions in force there
     * @param  array{signed: int, unsigned: int}  $equipment  the answers of its people about their equipment
     */
    public function of(array $acknowledgements, array $equipment): ?string
    {
        return $this->sentences([
            'Acuses de documentos' => array_map(fn (Acknowledgement $given): array => [$given->signature_id, $given->channel === AckChannel::Manual ? self::PAPER : self::UNSIGNED], $acknowledgements),
            'Respuestas sobre equipo' => [...array_fill(0, $equipment['signed'], [null, self::KEY]), ...array_fill(0, $equipment['unsigned'], [null, self::UNSIGNED])],
        ]);
    }

    /**
     * @param  array<string, list<array{0: string|null, 1: string}>>  $groups  by title: each one's acta, and its level otherwise
     */
    private function sentences(array $groups): ?string
    {
        $ids = array_values(array_filter(array_merge(...array_values(array_map(fn (array $group): array => array_column($group, 0), $groups))), is_string(...)));
        $summaries = $ids === [] ? [] : $this->records->summaries($ids);
        $lines = [];
        $signed = false;

        foreach ($groups as $title => $group) {
            $counts = array_count_values(array_map(fn (array $given): string => $given[0] !== null && isset($summaries[$given[0]]) ? $summaries[$given[0]]->levelLabel : $given[1], $group));
            $parts = array_values(array_filter(array_map(fn (string $label): ?string => isset($counts[$label]) ? "{$label}: {$counts[$label]}" : null, self::ORDER)));
            $parts === [] || $lines[] = "{$title}: ".implode(' · ', $parts).'.';
            $signed = $signed || array_diff(array_keys($counts), [self::UNSIGNED, self::PAPER]) !== [];
        }

        $signed && $lines[] = 'Cada acta de firma se verifica con su folio y su código QR.';

        return $lines === [] ? null : implode(' ', $lines);
    }
}
