<?php

declare(strict_types=1);

namespace App\Modules\Disclosure\Support;

use App\Modules\Disclosure\Actions\Acknowledge;
use App\Modules\Disclosure\Models\Acknowledgment;
use App\Modules\Disclosure\Models\Document;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * The acknowledgment of the policy as a document to sign (criterio C-53; spec «Firma por documento» §7): the request of a
 * person (its id is the reference) for the version in force in their work center, while they have not given it, in a company
 * with NOM-035. The text is the policy as the person reads it, every section with its heading and its list; it is signed with
 * a stroke, from the phone or at the center's tablet. A new version asks again (criterio C-53), so a superseded one is no
 * longer found and cannot be signed.
 */
final readonly class PolicySignableSource implements SignableSource
{
    public const string KIND = 'disclosure.policy';

    public function __construct(private Roster $roster, private PolicyStanding $standing, private WorkCenters $workCenters, private Companies $companies, private Acknowledge $acknowledge) {}

    public function kinds(): array
    {
        return [self::KIND];
    }

    public function find(string $kind, string $reference, Signer $signer, array $answer = []): ?SignableDocument
    {
        // An id of another shape is no request (and never reaches a uuid column); the acknowledgment takes no answer.
        if ($kind !== self::KIND || $answer !== [] || $signer->employeeId === null || preg_match(Signer::UUID, $reference) !== 1) {
            return null;
        }

        $request = Acknowledgment::query()->whereKey($reference)->where('employee_id', $signer->employeeId)->whereNull('acknowledged_at')->first();

        return $request === null ? null : $this->document($request);
    }

    public function signed(SignableDocument $document, Signer $signer, string $signatureId): bool
    {
        $request = Acknowledgment::query()->whereKey($document->reference)->where('employee_id', $signer->employeeId)->first();

        if ($request === null) {
            return false;
        }

        // Superseded or already given in between: the acta is not kept.
        try {
            $this->acknowledge->handle($request->employee_id, $request->document_id, $signatureId);
        } catch (ValidationException|ModelNotFoundException) {
            return false;
        }

        return true;
    }

    public function pendingFor(Signer $signer): array
    {
        $inForce = $signer->employeeId === null ? null : $this->standing->forCenter($this->roster->find($signer->employeeId)?->workCenterId);
        $request = $inForce === null ? null : Acknowledgment::query()->where('document_id', $inForce->documentId)->where('employee_id', $signer->employeeId)->whereNull('acknowledged_at')->first();
        $document = $request === null ? null : $this->document($request);

        return $document === null ? [] : [$document];
    }

    public function pendingCount(): int
    {
        if ($this->companies->current()->stopped('nom035')) {
            return 0;
        }

        $inForce = $this->standing->inForce(array_map(fn (WorkCenterSummary $center): string => $center->id, $this->workCenters->all()));
        $asked = [];

        // Of the people active in each center, those whose request of the version in force there is still open.
        foreach ($this->roster->activeIdsInMany(array_keys($inForce)) as $center => $people) {
            foreach ($people as $person) {
                $asked[$inForce[$center]->documentId.$person] = true;
            }
        }

        return Acknowledgment::query()->whereIn('document_id', array_map(fn (PolicyFact $fact): string => $fact->documentId, $inForce))->whereNull('acknowledged_at')->get(['document_id', 'employee_id'])
            ->filter(fn (Acknowledgment $request): bool => isset($asked[$request->document_id.$request->employee_id]))->count();
    }

    public function ability(): string
    {
        return 'manage-disclosure';
    }

    /**
     * Someone else's acta of a policy, to RH: the module's pages show RH every center's acknowledgments with no restriction by
     * center, so it is enough that the acknowledgment is still one of the company's.
     */
    public function mayPrint(string $kind, string $reference, int $userId): bool
    {
        return $kind === self::KIND && preg_match(Signer::UUID, $reference) === 1 && Acknowledgment::query()->whereKey($reference)->exists();
    }

    /**
     * The request as a document, while the person is active, its version is the one in force at their center and the company
     * has NOM-035.
     */
    private function document(Acknowledgment $request): ?SignableDocument
    {
        $company = $this->companies->current();
        $person = $this->roster->find($request->employee_id);
        // Whoever left the company signs nothing of it, whatever was asked of them before.
        $center = $person?->active === true ? $person->workCenterId : null;

        if ($company->stopped('nom035') || $center === null || $this->standing->forCenter($center)?->documentId !== $request->document_id) {
            return null;
        }

        $policy = Document::query()->findOrFail($request->document_id);
        $page = route('portal.policy.show', $company->slug);
        $sections = PolicyText::sections($policy->content, $this->workCenters->profile($center)->legalName ?? $company->tradeName);

        return new SignableDocument(self::KIND, $request->id, "Política de prevención de riesgos psicosociales, versión {$policy->version}", self::text($sections), null, true, true, $page, $page);
    }

    /**
     * The policy as plain text, in the order it is read: each section's heading, its words and its list.
     *
     * @param  list<array{key: string, heading: string, text: string, items: list<string>, listStyle: string|null}>  $sections
     */
    private static function text(array $sections): string
    {
        return implode("\n\n", array_map(function (array $section): string {
            $items = array_map(fn (string $item, int $n): string => match ($section['listStyle']) {
                // A list of a policy never reaches the z; past it, the number.
                'letters' => (range('a', 'z')[$n] ?? $n + 1).') '.$item,
                'numbers' => ($n + 1).'. '.$item,
                default => '- '.$item,
            }, $section['items'], array_keys($section['items']));

            return implode("\n", [$section['heading'], $section['text'], ...$items]);
        }, $sections));
    }
}
