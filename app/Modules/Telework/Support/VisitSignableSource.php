<?php

declare(strict_types=1);

namespace App\Modules\Telework\Support;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Telework\Actions\ConfirmVisitAuthorization;
use App\Modules\Telework\Enums\TeleworkerStatus;
use App\Modules\Telework\Models\Teleworker;
use App\Modules\Telework\Models\VisitAuthorization;
use App\Modules\Telework\Models\Workplace;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The person's authorization of a visit of the Comisión to their workplace (criterio C-12) as a document to sign (spec
 * «Firma por documento» §7): the request (its id is the reference) while it waits, of a workplace in use of the person, who
 * still works there, in a company with NOM-037. Signed from the phone with a stroke and the key, never at the tablet.
 */
final readonly class VisitSignableSource implements SignableSource
{
    public const string KIND = 'telework.visit';

    public function __construct(
        private WorkplaceAddress $address,
        private Roster $roster,
        private CommitteeGate $committee,
        private ReviewAccess $access,
        private Companies $companies,
        private ConfirmVisitAuthorization $confirm,
    ) {}

    public function kinds(): array
    {
        return [self::KIND];
    }

    public function find(string $kind, string $reference, Signer $signer, array $answer = []): ?SignableDocument
    {
        // Only the person authorizes; an id of another shape is no request; the authorization takes no answer.
        if ($kind !== self::KIND || $answer !== [] || $signer->employeeId === null || preg_match(Signer::UUID, $reference) !== 1) {
            return null;
        }

        $visit = $this->waiting($signer->employeeId)->find($reference);

        return $visit === null ? null : $this->document($visit, $signer->employeeId);
    }

    public function signed(SignableDocument $document, Signer $signer, string $signatureId): bool
    {
        // Authorized, cancelled or the workplace retired in between: the acta is not kept.
        try {
            $this->confirm->byEmployee($signer->employeeId ?? throw new ModelNotFoundException, $document->reference, null, $signatureId);
        } catch (ValidationException|ModelNotFoundException) {
            return false;
        }

        return true;
    }

    public function pendingFor(Signer $signer): array
    {
        if ($signer->employeeId === null) {
            return [];
        }

        $employeeId = $signer->employeeId;
        $visits = $this->waiting($employeeId)->orderBy('requested_at')->orderBy('id')->get()->all();

        return array_values(array_filter(array_map(fn (VisitAuthorization $visit): ?SignableDocument => $this->document($visit, $employeeId), $visits)));
    }

    public function pendingCount(): int
    {
        return $this->companies->current()->stopped('nom037') ? 0 : $this->open()->count();
    }

    public function ability(): string
    {
        return 'view-telework';
    }

    /** Someone else's acta, to RH or the Comisión of the workplace's center, as the authorization itself is read. */
    public function mayPrint(string $kind, string $reference, int $userId): bool
    {
        $visit = $kind === self::KIND && preg_match(Signer::UUID, $reference) === 1 ? VisitAuthorization::query()->find($reference) : null;
        $workplace = $visit === null ? null : Workplace::query()->find($visit->workplace_id);

        return $workplace !== null && (Gate::allows('manage-telework') || $this->committee->isMember($userId, $this->access->workCenterOf($workplace)));
    }

    /** The request as the person signs it, while they still work there and the company uses NOM-037. */
    private function document(VisitAuthorization $visit, string $employeeId): ?SignableDocument
    {
        $company = $this->companies->current();

        if ($company->stopped('nom037') || $this->roster->activeAmong([$employeeId]) === []) {
            return null;
        }

        $workplace = Workplace::query()->findOrFail($visit->workplace_id);
        $requested = $visit->requested_at->setTimezone(config()->string('app.display_timezone'))->isoFormat('D [de] MMMM [de] YYYY [a las] HH:mm');
        $text = "Autorizo la visita de la Comisión de Seguridad e Higiene a mi lugar de trabajo en {$this->address->line($workplace)}, que me pidió el {$requested}, para revisar que cumpla con la NOM-037-STPS-2023.";
        $page = route('portal.telework.show', $company->slug);

        return new SignableDocument(self::KIND, $visit->id, 'Autorización de visita a su lugar de trabajo', $text, null, true, false, $page, $page);
    }

    /**
     * The requests that wait for the person: neither authorized nor cancelled, of a workplace in use of theirs while they telework.
     *
     * @return Builder<VisitAuthorization>
     */
    private function waiting(string $employeeId): Builder
    {
        $teleworkers = Teleworker::query()->where('employee_id', $employeeId)->where('status', '!=', TeleworkerStatus::Ended)->select('id');

        return $this->open()->whereIn('workplace_id', Workplace::query()->whereIn('teleworker_id', $teleworkers)->whereNull('retired_at')->select('id'));
    }

    /** @return Builder<VisitAuthorization> */
    private function open(): Builder
    {
        return VisitAuthorization::query()->whereNull('cancelled_at')->whereNull('confirmed_at')->whereNull('document_path')
            ->whereIn('workplace_id', Workplace::query()->whereNull('retired_at')->select('id'));
    }
}
