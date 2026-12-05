<?php

declare(strict_types=1);

namespace App\Modules\Leave\Support;

use App\Modules\Leave\Actions\AcknowledgeStatement;
use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveStatement;
use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Organization\Data\NewcomerEntry;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Tenancy\Contracts\Companies;

/**
 * The annual statement of vacations (criterio C-10, LFT art. 81) as a document the person signs (spec «Firma por documento»
 * §7): its id is the reference, and its text is the sheet as it reads at the moment of signing, which the acta freezes (the
 * statement itself is computed on the fly from its period). Asked while the person has not confirmed it, is active and the
 * company uses Vacaciones; signed with a stroke, from the phone or at the center's tablet. Only issuing it again (a corrected
 * start date) asks again.
 */
final readonly class StatementSignableSource implements SignableSource
{
    public const string KIND = 'leave.statement';

    public function __construct(private StatementSheet $sheet, private Newcomers $people, private Companies $companies, private AcknowledgeStatement $acknowledge) {}

    public function kinds(): array
    {
        return [self::KIND];
    }

    public function find(string $kind, string $reference, Signer $signer, array $answer = []): ?SignableDocument
    {
        // An id of another shape is no statement (and never reaches a uuid column); the statement takes no answer.
        if ($kind !== self::KIND || $answer !== [] || $signer->employeeId === null || preg_match(Signer::UUID, $reference) !== 1) {
            return null;
        }

        $statement = LeaveStatement::query()->whereKey($reference)->where('employee_id', $signer->employeeId)->whereNull('acknowledged_at')->first();

        return $statement === null ? null : $this->document($statement);
    }

    public function signed(SignableDocument $document, Signer $signer, string $signatureId): bool
    {
        if ($signer->employeeId === null || preg_match(Signer::UUID, $document->reference) !== 1) {
            return false;
        }

        $statement = LeaveStatement::query()->whereKey($document->reference)->where('employee_id', $signer->employeeId)->lockForUpdate()->first();

        // Confirmed, issued again or changed in between: the acta is not kept, as the statement no longer reads as signed.
        if ($statement === null || $statement->acknowledged_at !== null || $this->document($statement)?->text !== $document->text) {
            return false;
        }

        $this->acknowledge->handle($signer->employeeId, $statement->id, $signatureId);

        return true;
    }

    public function pendingFor(Signer $signer): array
    {
        if ($signer->employeeId === null) {
            return [];
        }

        $statements = LeaveStatement::query()->where('employee_id', $signer->employeeId)->whereNull('acknowledged_at')->orderBy('issued_at')->orderBy('id')->get();

        return array_values(array_filter($statements->map(fn (LeaveStatement $statement): ?SignableDocument => $this->document($statement))->all()));
    }

    public function pendingCount(): int
    {
        if ($this->companies->current()->stopped('vacations')) {
            return 0;
        }

        $waiting = array_values(LeaveStatement::query()->whereNull('acknowledged_at')->get(['employee_id'])->map(fn (LeaveStatement $statement): string => $statement->employee_id)->all());
        $active = array_filter($this->people->findMany(array_values(array_unique($waiting))), fn (NewcomerEntry $person): bool => $person->active);

        return count(array_filter($waiting, fn (string $person): bool => isset($active[$person])));
    }

    public function ability(): string
    {
        return 'view-vacations';
    }

    /**
     * Someone else's acta of a statement, to whoever reads the statements: the module's pages show them every person's, with
     * no restriction by center, so it is enough that the statement is still one of the company's.
     */
    public function mayPrint(string $kind, string $reference, int $userId): bool
    {
        return $kind === self::KIND && preg_match(Signer::UUID, $reference) === 1 && LeaveStatement::query()->whereKey($reference)->exists();
    }

    /**
     * The statement as a document, while its person is active and the company uses Vacaciones. The person is read as their own
     * portal reads them: a profile still incomplete (no area, job or center) has the law too, and signs.
     */
    private function document(LeaveStatement $statement): ?SignableDocument
    {
        $company = $this->companies->current();

        if ($company->stopped('vacations') || $this->people->find($statement->employee_id)?->active !== true) {
            return null;
        }

        $year = LeaveEntitlement::query()->findOrFail($statement->leave_entitlement_id)->anniversary_on->year;
        $page = route('portal.vacations.statements.show', [$company->slug, $statement->id]);

        return new SignableDocument(self::KIND, $statement->id, "Constancia de vacaciones {$year}", self::text($this->sheet->for($statement)), null, true, true, $page, $page);
    }

    /**
     * The sheet as the person reads it and the printed statement says it, and what signing it says. Never when it was
     * confirmed: that is the signature itself.
     *
     * @param  array{company: string, name: string, startedOn: string, years: int, days: int, enjoyFrom: string, enjoyBy: string, premiumPercent: int, issuedOn: string, acknowledgedOn: string|null}  $sheet
     */
    private static function text(array $sheet): string
    {
        return implode("\n\n", [
            implode("\n", ['Constancia de vacaciones', $sheet['company'], 'Artículo 81 de la Ley Federal del Trabajo']),
            implode("\n", [
                "Persona: {$sheet['name']}",
                'Antigüedad: '.$sheet['years'].($sheet['years'] === 1 ? ' año' : ' años').", desde el {$sheet['startedOn']}",
                'Vacaciones: '.$sheet['days'].($sheet['days'] === 1 ? ' día' : ' días'),
                "Disfrute: desde el {$sheet['enjoyFrom']}; dentro de los seis meses siguientes, antes del {$sheet['enjoyBy']}",
                "Prima: {$sheet['premiumPercent']} % sobre los días de vacaciones",
                "Emitida el {$sheet['issuedOn']}",
            ]),
            'Esta constancia la entrega la empresa cada año, como lo pide el artículo 81 de la Ley Federal del Trabajo.',
            'Firmo que recibí esta constancia.',
        ]);
    }
}
