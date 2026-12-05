<?php

declare(strict_types=1);

namespace Database\Seeders\Demo\Stories;

use App\Modules\Campaigns\Enums\CampaignKind;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Disclosure\Actions\Acknowledge;
use App\Modules\Disclosure\Actions\IssuePageLink;
use App\Modules\Disclosure\Actions\PublishContent;
use App\Modules\Disclosure\Actions\PublishPolicy;
use App\Modules\Disclosure\Actions\PublishResults;
use App\Modules\Disclosure\Actions\RecordDissemination;
use App\Modules\Disclosure\Actions\RecordManualAcknowledgments;
use App\Modules\Disclosure\Actions\RequestAcknowledgments;
use App\Modules\Disclosure\Actions\SaveDraft;
use App\Modules\Disclosure\Actions\StartContentDraft;
use App\Modules\Disclosure\Actions\StartPolicyDraft;
use App\Modules\Disclosure\Enums\DocumentKind;
use App\Modules\Disclosure\Enums\Medium;
use App\Modules\Disclosure\Models\Document;
use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Data\Stroke;
use App\Modules\WorkerAccess\Contracts\WorkerBadges;
use Carbon\CarbonImmutable;
use Database\Seeders\Demo\DemoClock;
use Database\Seeders\Demo\DemoContext;
use Database\Seeders\Demo\DemoPerson;
use Database\Seeders\Demo\DemoRoster;
use Database\Seeders\Demo\DemoStory;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * Difusión at Alba del Bajío. Before the first evaluation, HR published the policy of Guía IV with its responsibles and
 * resources, and the blocks of 5.7 the company writes (violence, prevention, complaints and health effects), to every center;
 * every person was asked to confirm it. Over the next two weeks the production shifts of the plant signed it on paper, the
 * first three of the rest signed it at the tablet with their new badge (real actas, «Firmado en la tableta»), and everyone
 * else confirmed it from their link; the people kept for the door have it pending, so a visitor confirms it live. When the first
 * evaluation closed, HR published its results to each center that has them (Monterrey only applied the Guía I), the plant's
 * with the measures of its Programa, and told it in a meeting. A poster in each center and the permanent page of the workers
 * complete the disclosure.
 */
final readonly class DisclosureStory implements DemoStory
{
    private const int PUBLISHED_DAYS_AGO = 200;

    private const array SHIFTS = ['Producción turno 1', 'Producción turno 2'];

    /** How many sign the policy at the tablet with a badge, so the panel has actas to print. */
    private const int AT_THE_TABLET = 3;

    /** A short line of a signature, as the tablet's pad sends it. */
    private const array STROKE = ['w' => 1000, 'h' => 400, 'strokes' => [[[80, 260], [180, 140], [300, 250], [420, 130], [560, 240]]]];

    private const string RESPONSIBLES = 'La dirección general, la gerencia de cada centro y la jefatura de Recursos Humanos aplican esta política; los supervisores y jefes de área la ponen en práctica con sus equipos y reciben capacitación para hacerlo.';

    private const string RESOURCES = 'Un presupuesto anual para capacitación y sensibilización, el canal de quejas y denuncias, el tiempo de las reuniones de arranque de turno para difundirla y el acompañamiento de Recursos Humanos en cada centro.';

    /** The blocks of 5.7 the company writes; the health effects keep the base text the module gives. */
    private const array BLOCKS = [
        'violence_measures' => 'Toda queja por malos tratos, acoso o violencia laboral se recibe por el canal de quejas y la atienden personas designadas por la dirección, nunca alguien contra su propio puesto. Se investiga con confidencialidad, se protege a quien la presenta y las conductas comprobadas se sancionan conforme al Reglamento Interior de Trabajo.',
        'prevention_measures' => 'Revisamos las cargas de trabajo y la rotación de turnos con cada supervisor, fijamos un tope de horas extra por semana, damos capacitación a los mandos sobre liderazgo y trato, y evaluamos los factores de riesgo psicosocial en cada centro para ajustar el programa de intervención.',
        'complaint_mechanism' => 'Las quejas y denuncias se presentan, de forma anónima o confidencial, desde el cartel o el enlace del canal de quejas, disponible para todo el personal. También puede acudir con Recursos Humanos de su centro.',
    ];

    public function __construct(
        private StartPolicyDraft $startPolicy,
        private StartContentDraft $startContent,
        private SaveDraft $save,
        private PublishPolicy $publishPolicy,
        private PublishContent $publishContent,
        private RequestAcknowledgments $request,
        private Acknowledge $acknowledge,
        private RecordManualAcknowledgments $manual,
        private RecordDissemination $dissemination,
        private PublishResults $results,
        private IssuePageLink $pageLink,
        private WorkerBadges $badges,
        private DocumentSignatures $signatures,
        /** @var iterable<SignableSource> */
        #[Tag(SignableSource::TAG)] private iterable $sources,
    ) {}

    public function tell(DemoContext $context): void
    {
        $hr = $context->hr->id;
        $policy = DemoClock::at('-'.self::PUBLISHED_DAYS_AGO.' days', fn (): Document => $this->publish($hr));
        $confirmed = $this->confirm($policy, $hr);

        foreach (array_keys(DemoRoster::CENTERS) as $center) {
            DemoClock::at('-'.(self::PUBLISHED_DAYS_AGO - 2).' days', fn () => $this->dissemination->handle(
                $context->center($center), Medium::Poster->value, ['a', 'b', 'c', 'd', 'f'], CarbonImmutable::now(DemoClock::TIMEZONE)->toDateString(),
                'Cartel de la política y de las medidas en el comedor y en la entrada.', $hr,
            ));
        }

        $published = $this->publishResults($context, $hr);
        Log::info('demo.disclosure_seeded', ['confirmed' => $confirmed, 'results_published' => $published]);
    }

    /** HR writes the policy from the example of Guía IV and the blocks of 5.7, publishes them to every center and asks for confirmations. */
    private function publish(int $hr): Document
    {
        $draft = $this->startPolicy->handle($hr);
        $this->save->handle($draft->id, array_map(fn (array $section): array => [
            'key' => $section['key'],
            'text' => match ($section['key']) {
                'responsibles' => self::RESPONSIBLES,
                'resources' => self::RESOURCES,
                default => $section['text'],
            },
            'items' => $section['items'],
        ], $draft->content));
        $policy = $this->publishPolicy->handle($draft->id, null, ['a', 'b', 'c'], true, $hr);

        foreach ([...array_keys(self::BLOCKS), DocumentKind::HealthEffects->value] as $kind) {
            $block = $this->startContent->handle(DocumentKind::from($kind), $hr);

            if (isset(self::BLOCKS[$kind])) {
                $this->save->handle($block->id, [['key' => 'body', 'text' => self::BLOCKS[$kind], 'items' => []]]);
            }

            $this->publishContent->handle($block->id, null, $hr);
        }

        // The listener of PolicyPublished asks too, later on the queue; asking twice adds nothing.
        $this->request->handle($policy->id);
        $this->pageLink->handle($hr);

        return $policy;
    }

    /**
     * The person gets a badge, chooses its PIN and signs the policy at the tablet: a real acta, through the contracts.
     */
    private function signAtTablet(string $employeeId): void
    {
        $badge = $this->badges->issue($employeeId);
        $this->badges->choosePin($badge->code, '482913') ?? throw new LogicException('The demo badge got no PIN.');
        $signer = Signer::person($employeeId);
        $source = $this->policySource();
        $document = $source->pendingFor($signer)[0] ?? throw new LogicException('The demo policy is not pending.');
        $stroke = Stroke::fromInput(self::STROKE) ?? throw new LogicException('The demo stroke is not valid.');
        $result = $this->signatures->signWithBadge($document, $badge->badgeId, $employeeId, $stroke, fn (string $acta, SignableDocument $signed): bool => $source->signed($signed, $signer, $acta));

        $result->signatureId ?? throw new LogicException("The demo policy was not signed: {$result->status}.");
    }

    private function policySource(): SignableSource
    {
        foreach ($this->sources as $source) {
            if (in_array('disclosure.policy', $source->kinds(), true)) {
                return $source;
            }
        }

        throw new LogicException('No module hands out the policy to sign.');
    }

    /**
     * The plant's shifts sign on paper at a start-of-shift meeting; the rest confirm from their link over two weeks (everyone
     * joined before the publication: see DemoRoster). Nobody kept for the door confirms.
     */
    private function confirm(Document $policy, int $hr): int
    {
        $shifts = [];
        $count = 0;

        foreach (DemoRoster::people() as $n => $person) {
            if ($person->reservedForDoor) {
                continue;
            }

            $id = DemoRoster::employeeId($person->key);

            if ($this->onShift($person)) {
                $shifts[] = $id;
            } else {
                $day = self::PUBLISHED_DAYS_AGO - 1 - $n % 14;
                $atTablet = $count < self::AT_THE_TABLET;
                DemoClock::at("-{$day} days", fn () => $atTablet ? $this->signAtTablet($id) : $this->acknowledge->handle($id, $policy->id), 8 * 60 + $n % 600);
                $count++;
            }
        }

        $count += DemoClock::at('-'.(self::PUBLISHED_DAYS_AGO - 5).' days', fn (): int => $this->manual->handle(
            $policy->id, $shifts, CarbonImmutable::now(DemoClock::TIMEZONE)->toDateString(), 'Lista de firmas de la reunión de arranque de turno.', $hr,
        ));

        return $count;
    }

    /**
     * Once the first evaluation closed, HR publishes its results to each center that has them, the plant's with the measures
     * of its Programa, and tells them at a meeting.
     */
    private function publishResults(DemoContext $context, int $hr): int
    {
        $plant = $context->center('plant');
        $published = 0;

        foreach (Campaign::query()->where('kind', CampaignKind::Nom035Evaluation)->whereNotNull('closed_at')->orderBy('closed_at')->get() as $campaign) {
            if ($campaign->instruments === ['nom035.guide-i']) {
                continue;
            }

            DemoClock::at('-165 days', function () use ($campaign, $plant, $hr): void {
                $this->results->handle($campaign->id, $hr, $campaign->work_center_id === $plant);
                $this->dissemination->handle(
                    $campaign->work_center_id, Medium::Meeting->value, ['e'], CarbonImmutable::now(DemoClock::TIMEZONE)->toDateString(),
                    'Reunión con el personal para presentar los resultados de la evaluación.', $hr,
                );
            });
            $published++;
        }

        return $published;
    }

    private function onShift(DemoPerson $person): bool
    {
        return $person->centerKey === 'plant' && in_array($person->area, self::SHIFTS, true);
    }
}
