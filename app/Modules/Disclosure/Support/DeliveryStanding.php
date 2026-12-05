<?php

declare(strict_types=1);

namespace App\Modules\Disclosure\Support;

use App\Modules\Disclosure\Models\Acknowledgment;
use App\Modules\Disclosure\Models\DisseminationRecord;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Signatures\Contracts\SignatureRecords;

/**
 * How the disclosure stands in each work center (criteria C-52 and C-53): which incisos of 5.7 a physical means covered, and
 * how many of the people active today confirmed the version of the policy in force. Each is read once for all the centers (a
 * fixed number of queries, whatever their number).
 */
final readonly class DeliveryStanding
{
    /** How a confirmation without an acta was given: in the person's link (without a key) or on paper, recorded by RH. */
    public const string UNSIGNED = 'Confirmación sin firma';

    public const string PAPER = 'En papel';

    public function __construct(private Roster $roster, private SignatureRecords $signatures) {}

    /**
     * @param  list<string>  $workCenterIds
     * @return array<string, list<string>> the incisos covered, by work center id; a center with no means is left out.
     */
    public function recordedItems(array $workCenterIds): array
    {
        $covered = [];

        foreach (DisseminationRecord::query()->whereIn('work_center_id', $workCenterIds)->get(['work_center_id', 'covered_items']) as $record) {
            $covered[$record->work_center_id] = array_values(array_unique([...$covered[$record->work_center_id] ?? [], ...$record->covered_items]));
        }

        return $covered;
    }

    /**
     * @param  array<string, PolicyFact>  $inForce  The policy in force by work center id.
     * @return array<string, array{active: int, confirmed: int}> by work center id of those with a policy.
     */
    public function acknowledgments(array $inForce): array
    {
        $active = $this->roster->activeIdsInMany(array_keys($inForce));
        $documents = array_values(array_unique(array_map(fn (PolicyFact $fact): string => $fact->documentId, $inForce)));
        $confirmed = [];

        foreach (Acknowledgment::query()->whereIn('document_id', $documents)->whereNotNull('acknowledged_at')->get(['document_id', 'employee_id']) as $ack) {
            $confirmed[$ack->document_id][$ack->employee_id] = true;
        }

        return $this->count($inForce, $active, $confirmed);
    }

    /**
     * The confirmations of the people active today counted by how they were given (spec «Firma por documento» §6): the level
     * of each acta («Firmado con su llave», «Firmado en la tableta»), then «Confirmación sin firma» and «En papel». Only the
     * kinds there are; a center nobody confirmed has none.
     *
     * @param  array<string, PolicyFact>  $inForce  The policy in force by work center id.
     * @return array<string, array<string, int>> by work center id of those with a policy: the count by label
     */
    public function levels(array $inForce): array
    {
        $active = $this->roster->activeIdsInMany(array_keys($inForce));
        $acks = Acknowledgment::query()->whereIn('document_id', array_map(fn (PolicyFact $fact): string => $fact->documentId, $inForce))->whereNotNull('acknowledged_at')
            ->get(['document_id', 'employee_id', 'channel', 'signature_id'])->keyBy(fn (Acknowledgment $ack): string => $ack->document_id.$ack->employee_id);
        $ids = array_values(array_filter($acks->map(fn (Acknowledgment $ack): ?string => $ack->signature_id)->all()));
        $actas = $ids === [] ? [] : $this->signatures->summaries($ids);
        $levels = [];

        foreach ($inForce as $center => $fact) {
            $counts = [];

            foreach ($active[$center] ?? [] as $person) {
                $ack = $acks->get($fact->documentId.$person);

                if ($ack !== null) {
                    $label = $ack->signature_id === null ? null : $actas[$ack->signature_id]->levelLabel ?? null;
                    $label ??= $ack->channel === 'manual' ? self::PAPER : self::UNSIGNED;
                    $counts[$label] = ($counts[$label] ?? 0) + 1;
                }
            }

            // The actas first, the strongest level first («con su llave» sorts before «en la tableta»), then the rest.
            $signed = array_diff_key($counts, [self::UNSIGNED => true, self::PAPER => true]);
            ksort($signed);
            $levels[$center] = [...$signed, ...array_filter([self::UNSIGNED => $counts[self::UNSIGNED] ?? 0, self::PAPER => $counts[self::PAPER] ?? 0])];
        }

        return $levels;
    }

    /**
     * @param  array<string, PolicyFact>  $inForce
     * @param  array<string, list<string>>  $active
     * @param  array<string, array<string, true>>  $confirmed
     * @return array<string, array{active: int, confirmed: int}>
     */
    private function count(array $inForce, array $active, array $confirmed): array
    {
        $counts = [];

        foreach ($inForce as $center => $fact) {
            $people = $active[$center] ?? [];
            $counts[$center] = ['active' => count($people), 'confirmed' => count(array_filter($people, fn (string $id): bool => isset($confirmed[$fact->documentId][$id])))];
        }

        return $counts;
    }
}
