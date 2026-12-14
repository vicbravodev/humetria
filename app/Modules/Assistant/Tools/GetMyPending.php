<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Tools;

use App\Models\User;
use App\Modules\Assistant\Data\AssistantScope;
use App\Modules\Assistant\Data\ToolCard;
use App\Modules\Assistant\Support\PanelLinks;
use App\Modules\Assistant\Support\ScopeGuard;
use App\Modules\Tenancy\Contracts\PendingCounts;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * What waits for the person themselves in each tool (their Pendientes): how many requests, cases or reviews, counted.
 * Never who asked, what a complaint is about or the page of each one: the person opens Pendientes for that.
 */
final readonly class GetMyPending implements Tool
{
    /** How each tool's count reads, in the singular and the plural, by tool (PendingInbox::TOOLS), in the menu's order. */
    private const array LABELS = [
        'vacations' => ['solicitud de vacaciones por atender', 'solicitudes de vacaciones por atender'],
        'expenses' => ['solicitud de gastos por atender', 'solicitudes de gastos por atender'],
        'attendance' => ['marca de asistencia por revisar', 'marcas de asistencia por revisar'],
        'onboarding' => ['expediente de ingreso por revisar', 'expedientes de ingreso por revisar'],
        'signups' => ['solicitud de alta por revisar', 'solicitudes de alta por revisar'],
        'recruitment' => ['pendiente de reclutamiento por atender', 'pendientes de reclutamiento por atender'],
        'complaints' => ['denuncia por acusar de recibo', 'denuncias por acusar de recibo'],
        'telework' => ['centro con accidentes sin revisar', 'centros con accidentes sin revisar'],
        'screenings' => ['evaluación con personas por canalizar', 'evaluaciones con personas por canalizar'],
        'channels' => ['texto nuevo de WhatsApp por aceptar', 'textos nuevos de WhatsApp por aceptar'],
    ];

    public function __construct(
        private AssistantScope $scope,
        private PendingCounts $pending,
        private PanelLinks $links,
        private ScopeGuard $guard,
    ) {}

    public function description(): string
    {
        return 'Lo que espera a la persona que pregunta en sus herramientas (sus Pendientes): cuántas solicitudes de vacaciones, gastos, marcas de asistencia, expedientes de ingreso, solicitudes de alta por enlace, pendientes de reclutamiento, denuncias por acusar, accidentes de NOM-037 y personas por canalizar de la Guía I le toca atender, y si como dueño le falta aceptar el texto nuevo de WhatsApp. Solo conteos. Para lo que le falta a la empresa en sus normas, usa ListPendingActions. No recibe argumentos.';
    }

    public function handle(Request $request): string
    {
        $this->guard->check($this->scope);
        $counts = $this->pending->counts(User::query()->findOrFail($this->scope->userId));

        if ($counts === []) {
            return (new ToolCard('list', 'Tus pendientes', note: 'Ninguna de tus herramientas tiene pendientes que te toque atender.'))->toJson();
        }

        $rows = [];

        foreach (self::LABELS as $tool => [$one, $many]) {
            $count = $counts[$tool] ?? 0;

            if ($count > 0) {
                $rows[] = ['kind' => 'pending_'.$tool, 'title' => $count.' '.($count === 1 ? $one : $many), 'detail' => null, 'due' => null];
            }
        }

        return (new ToolCard(
            'list',
            'Tus pendientes',
            $rows,
            $this->links->pending(),
            $rows === [] ? 'Estás al día: nada espera por ti en tus herramientas.' : null,
        ))->toJson();
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
