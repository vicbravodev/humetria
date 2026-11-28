<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Tools;

use App\Modules\Assistant\Contracts\TellsLiveFacts;
use App\Modules\Assistant\Data\AssistantScope;
use App\Modules\Assistant\Data\ToolCard;
use App\Modules\Assistant\Support\PanelLinks;
use App\Modules\Assistant\Support\ScopeGuard;
use App\Modules\Onboarding\Contracts\OnboardingStanding;
use App\Modules\Recruitment\Contracts\RecruitmentStanding;
use App\Modules\Tenancy\Contracts\CompanyModules;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * What waits in Reclutamiento and Ingresos, each a count with where it is acted on: vacancies without their salary range,
 * applications nobody has looked at in more than 5 days, offers sent without an answer, ARCO requests about to run out and
 * onboardings that still owe a document. Read through the standings of both modules; never a candidate, a person nor a
 * vacancy by its name.
 */
final readonly class GetRecruitmentStatus implements TellsLiveFacts, Tool
{
    public function __construct(
        private AssistantScope $scope,
        private RecruitmentStanding $recruitment,
        private OnboardingStanding $onboarding,
        private CompanyModules $modules,
        private PanelLinks $links,
        private ScopeGuard $guard,
    ) {}

    public function description(): string
    {
        return 'Lo que espera en reclutamiento e ingresos, con su enlace: vacantes sin rango salarial, postulaciones sin revisar desde hace más de 5 días, ofertas sin respuesta, solicitudes de datos (ARCO) por vencer e ingresos con documentos pendientes. Solo conteos, nunca nombres. No recibe argumentos.';
    }

    public function handle(Request $request): string
    {
        $this->guard->check($this->scope);
        $items = $this->items();
        $first = $items[0] ?? null;

        return (new ToolCard(
            'list',
            'Reclutamiento e ingresos',
            array_map(fn (array $item): array => array_intersect_key($item, ['title' => true, 'link' => true]), $items),
            note: $items === [] ? 'Nada espera en reclutamiento ni en ingresos por ahora.' : null,
            next: match (true) {
                $first === null => null,
                $first['key'] === 'recruitment.vacancies_without_range' && $this->scope->canSee('manage-vacancies') => ['label' => 'Analizar con IA', 'link' => $first['link']],
                default => ['label' => 'Ir al primer pendiente', 'link' => $first['link']],
            },
        ))->toJson();
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    /**
     * One line per count that is not zero, and the invitation of the vacancies and of Ingresos with the most urgent of each:
     * an ARCO request first, because its legal clock runs (C-09).
     */
    public function facts(): array
    {
        $this->guard->check($this->scope);
        $items = $this->items();
        $facts = array_column($items, 'title', 'key');
        // Stable: of the same urgency, the one first in the panel invites.
        usort($items, fn (array $left, array $right): int => $left['urgency'] <=> $right['urgency']);

        foreach ($items as $item) {
            $facts["invite.{$item['invite']}"] ??= $item['ask'];
        }

        return $facts;
    }

    /**
     * @return list<array{key: string, invite: string, urgency: int, title: string, ask: string, link: string}> in the order of the panel
     */
    private function items(): array
    {
        $items = [];

        if ($this->sees('view-recruitment', 'recruitment')) {
            $standing = $this->recruitment->current();
            $vacancies = $this->links->recruitment();
            $vacancy = $standing->vacancyWithoutRangeId;
            $items = [
                ['recruitment.vacancies_without_range', 1, 'La', $standing->vacanciesWithoutRange, '{1} :count vacante abierta sin rango salarial|[2,*] :count vacantes abiertas sin rango salarial', $vacancy !== null && $this->scope->canSee('manage-vacancies') ? $this->links->vacancyEdit($vacancy) : $vacancies],
                ['recruitment.applications_awaiting_review', 2, 'La', $standing->applicationsAwaitingReview, '{1} :count postulación sin revisar desde hace más de 5 días|[2,*] :count postulaciones sin revisar desde hace más de 5 días', $vacancies],
                ['recruitment.offers_unanswered', 3, 'La', $standing->offersAwaitingAnswer, '{1} :count oferta sin respuesta|[2,*] :count ofertas sin respuesta', $this->links->recruitmentOffers()],
                ['recruitment.data_requests_due', 0, 'La', $standing->dataRequestsDueSoon, '{1} :count solicitud de datos por vencer|[2,*] :count solicitudes de datos por vencer', $this->scope->canSee('manage-candidate-privacy') ? $this->links->recruitmentPrivacy() : $vacancies],
            ];
        }

        if ($this->sees('view-onboarding', 'onboarding')) {
            $items[] = ['onboarding.pending_documents', 0, 'Lo', $this->onboarding->current()->withPendingDocuments, '{1} :count ingreso con documentos pendientes|[2,*] :count ingresos con documentos pendientes', $this->links->onboarding()];
        }

        $told = [];

        // The invitation names what it counts by its gender and number: «¿La revisamos?», «¿Los revisamos?».
        foreach ($items as [$key, $urgency, $pronoun, $count, $line, $link]) {
            if ($count > 0) {
                $title = trans_choice($line, $count);
                $told[] = ['key' => $key, 'invite' => explode('.', $key)[0], 'urgency' => $urgency, 'title' => $title, 'ask' => "{$title}. ¿{$pronoun}".($count === 1 ? '' : 's').' revisamos?', 'link' => $link];
            }
        }

        return $told;
    }

    /** Whether the person sees the area of `$permission` in the panel and the company has its module. */
    private function sees(string $permission, string $module): bool
    {
        return $this->scope->canSee($permission) && $this->modules->enabled($this->scope->tenantId, $module);
    }
}
