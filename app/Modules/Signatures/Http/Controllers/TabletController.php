<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Http\Controllers;

use App\Modules\Attendance\Contracts\PairedScreens;
use App\Modules\Attendance\Data\PairedScreen;
use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Http\Requests\TabletIdentifyRequest;
use App\Modules\Signatures\Http\Requests\TabletStepRequest;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\DocumentKinds;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Signatures\Support\SignPages;
use App\Modules\Signatures\Support\TabletTicket;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\WorkerAccess\Contracts\WorkerBadges;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * «Documentos por firmar» on the center's tablet (spec §10): only a screen paired with the center that RH allowed to take marks
 * gets past the first line (any other cause, the same 404, before a badge is read). The badge and its PIN name the person, and
 * only then are their documents listed: those signed on the tablet with a stroke. Every way they fail gets `not_recognized`. The
 * screen remembers nobody: each answer hands out a ticket of one use (TabletTicket); a ticket spent, of another screen, expired,
 * or whose badge is no longer good gets `start_over`. Signing takes the ticket of the document opened, the stroke and the PIN of
 * that same badge again, and signs only the text that was shown (else `changed`): an acta of medium level that keeps the badge.
 * Logs carry ids only.
 */
final readonly class TabletController
{
    public function __construct(private WorkerBadges $badges, private Newcomers $people) {}

    public function show(Request $request, string $tenant, PairedScreens $screens, Companies $companies, WorkCenters $centers, Timezones $timezones): SymfonyResponse
    {
        $screen = $screens->current($request) ?? abort(404);
        $timezone = $timezones->forCenter($screen->workCenterId);

        // A shared screen: the browser never keeps the page to show it again from its history.
        $page = Inertia::render('signatures/tablet', [
            'company' => $companies->current()->tradeName,
            'center' => $centers->findActive($screen->workCenterId)->name ?? '',
            'idleSeconds' => config()->integer('signatures.tablet_idle_seconds'),
            'kioskUrl' => route('attendance.device.kiosk.show', $tenant),
            'urls' => [
                'identify' => route('signatures.tablet.identify', $tenant),
                'open' => route('signatures.tablet.open', $tenant),
                'sign' => route('signatures.tablet.sign', $tenant),
            ],
            // The clock on the screen is the center's and the server's, whatever the tablet's.
            'timezone' => $timezone,
            'timezoneLabel' => $timezones->label($timezone),
            'now' => CarbonImmutable::now()->getTimestampMs(),
        ])->toResponse($request);
        $page->headers->set('Cache-Control', 'no-store, private');

        return $page;
    }

    public function identify(TabletIdentifyRequest $request): JsonResponse
    {
        $screen = $request->screen();
        $signed = $this->badges->verify($request->badge(), $request->pin());
        $person = $signed === null ? null : $this->person($signed->employeeId);

        if ($signed === null || $person === null) {
            // The screen only: never the badge, the PIN nor the address.
            Log::info('signatures.tablet_badge_refused', ['kiosk_id' => $screen->kioskId]);

            return self::json(['reason' => 'not_recognized'], 422);
        }

        return self::json($this->listed($screen, $signed->badgeId, $person));
    }

    public function open(TabletStepRequest $request): JsonResponse
    {
        [$screen, $badgeId, $person] = $this->step($request);
        $document = self::document($request->kind(), $request->reference(), $person);

        if ($document === null) {
            return self::json(['reason' => 'changed', ...$this->listed($screen, $badgeId, $person)], 422);
        }

        return self::json(['document' => SignPages::documentProps($document), 'ticket' => TabletTicket::issue($screen->kioskId, $badgeId, TabletTicket::showing($document))]);
    }

    public function sign(TabletStepRequest $request, DocumentSignatures $signatures): JsonResponse
    {
        [$screen, $badgeId, $person, $shown] = $this->step($request);
        $shown ?? throw new HttpResponseException(self::json(['reason' => 'start_over'], 422));
        $again = $this->badges->verify($request->badge(), $request->pin());
        $document = self::document($shown['kind'], $shown['reference'], $person);

        // The PIN of the same badge again; another one, or a wrong one, signs nothing: the PIN once more, on the same document.
        if ($again?->badgeId !== $badgeId) {
            Log::info('signatures.tablet_badge_refused', ['kiosk_id' => $screen->kioskId]);

            return self::json(['reason' => 'not_recognized', 'ticket' => TabletTicket::issue($screen->kioskId, $badgeId, $shown)], 422);
        }

        // Only the text the person read: another one is not theirs to sign.
        if ($document === null || TabletTicket::fingerprint($document) !== $shown['fingerprint']) {
            return $this->refused($screen, $badgeId, $person, 'changed');
        }

        $source = SignPages::source($document->kind);
        $signer = Signer::person($person['id']);
        $result = $signatures->signWithBadge($document, $badgeId, $person['id'], $request->stroke(), fn (string $id, SignableDocument $frozen): bool => $source->signed($frozen, $signer, $id));
        $acta = $result->signatureId === null ? null : Signature::query()->find($result->signatureId);

        if ($acta === null) {
            return $result->status === 'changed' ? $this->refused($screen, $badgeId, $person, 'changed') : self::json(['reason' => 'start_over'], 422);
        }

        return self::json(['signed' => ['title' => $acta->title, 'folio' => SignatureFolio::of($acta)], ...$this->listed($screen, $badgeId, $person)]);
    }

    /**
     * The screen, the badge and the person of a step after the PIN, and the document its ticket was given for: the ticket spent at
     * this screen, its badge still good.
     *
     * @return array{PairedScreen, string, array{id: string, name: string}, array{kind: string, reference: string, fingerprint: string}|null}
     */
    private function step(TabletStepRequest $request): array
    {
        $screen = $request->screen();
        $held = TabletTicket::spend($request->ticket(), $screen->kioskId);
        $signed = $held === null ? null : $this->badges->stillValid($held['badge']);
        $person = $signed === null ? null : $this->person($signed->employeeId);

        if ($held === null || $signed === null || $person === null) {
            throw new HttpResponseException(self::json(['reason' => 'start_over'], 422));
        }

        return [$screen, $signed->badgeId, $person, $held['shown']];
    }

    /**
     * The person a badge names, read as their own portal reads them (a profile still incomplete too); null outside the company
     * or without a name, which their acta needs.
     *
     * @return array{id: string, name: string}|null
     */
    private function person(string $employeeId): ?array
    {
        $person = $this->people->find($employeeId);

        return $person?->name === null ? null : ['id' => $person->id, 'name' => $person->name];
    }

    /**
     * A document of the person signed on the tablet with a stroke, as its module gives it now; null otherwise.
     *
     * @param  array{id: string, name: string}  $person
     */
    private static function document(string $kind, string $reference, array $person): ?SignableDocument
    {
        $document = SignPages::find($kind, $reference, Signer::person($person['id']));

        return $document !== null && $document->onTablet && $document->withStroke ? $document : null;
    }

    /**
     * Who the badge named, the documents waiting for them on the tablet (never the contract, equipment nor visits, which the
     * modules hand out off the tablet), and the ticket of the next step.
     *
     * @param  array{id: string, name: string}  $person
     * @return array{name: string, documents: list<array{kind: string, reference: string, title: string, label: string}>, ticket: string}
     */
    private function listed(PairedScreen $screen, string $badgeId, array $person): array
    {
        $documents = array_values(array_filter(SignPages::waitingFor(Signer::person($person['id'])), fn (SignableDocument $document): bool => $document->onTablet && $document->withStroke));

        return [
            'name' => $person['name'],
            'documents' => array_map(fn (SignableDocument $document): array => ['kind' => $document->kind, 'reference' => $document->reference, 'title' => $document->title, 'label' => DocumentKinds::label($document->kind)], $documents),
            'ticket' => TabletTicket::issue($screen->kioskId, $badgeId),
        ];
    }

    /** @param  array{id: string, name: string}  $person */
    private function refused(PairedScreen $screen, string $badgeId, array $person, string $reason): JsonResponse
    {
        // Ids only: never the stroke, the PIN nor the text.
        Log::warning('signatures.refused', ['kiosk_id' => $screen->kioskId, 'status' => $reason]);

        return self::json(['reason' => $reason, ...$this->listed($screen, $badgeId, $person)], 422);
    }

    /** @param  array<string, mixed>  $body */
    private static function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store, private');
    }
}
