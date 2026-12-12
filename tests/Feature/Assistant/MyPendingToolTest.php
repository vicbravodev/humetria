<?php

declare(strict_types=1);

use App\Data\PendingItem;
use App\Modules\Assistant\Tools\GetMyPending;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;

mutates(GetMyPending::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    $this->scope = assistantScopeIn($this->tenant, TenantRole::Viewer);
});

/** `$count` rows of `$tool` with a person, a complaint's title and the page of each: what the tool must never pass on. */
function revealingRows(string $tool, int $count): array
{
    return array_map(fn (int $index): PendingItem => new PendingItem($tool, "Acoso en el turno nocturno {$index}", 'Mariana López', 'Planta Apodaca', '2026-11-20', null, "/admin/acme/{$tool}/{$index}", 'Revisar'), range(1, $count));
}

it('tells how much waits for the person in each tool, in words', function (): void {
    tagPendingWork(
        pendingWorkSource('vacations', revealingRows('vacations', 4)),
        pendingWorkSource('complaints', revealingRows('complaints', 1)),
        pendingWorkSource('expenses', []),
    );

    $card = toolCard(GetMyPending::class, $this->scope);

    expect($card['render'])->toBe('list')
        ->and($card['title'])->toBe('Tus pendientes')
        ->and(array_column($card['rows'], 'title'))->toBe(['4 solicitudes de vacaciones por atender', '1 denuncia por acusar de recibo'])
        ->and($card['link'])->toBe("/admin/{$this->tenant->slug}/pending")
        ->and($card['note'])->toBeNull();
});

it('names each tool in the singular and the plural', function (string $module, int $count): void {
    $labels = [
        'vacations' => ['1 solicitud de vacaciones por atender', '3 solicitudes de vacaciones por atender'],
        'expenses' => ['1 solicitud de gastos por atender', '3 solicitudes de gastos por atender'],
        'attendance' => ['1 marca de asistencia por revisar', '3 marcas de asistencia por revisar'],
        'onboarding' => ['1 expediente de ingreso por revisar', '3 expedientes de ingreso por revisar'],
        'recruitment' => ['1 pendiente de reclutamiento por atender', '3 pendientes de reclutamiento por atender'],
        'complaints' => ['1 denuncia por acusar de recibo', '3 denuncias por acusar de recibo'],
        'nom037' => ['1 centro con accidentes sin revisar', '3 centros con accidentes sin revisar'],
        'nom035' => ['1 evaluación con personas por canalizar', '3 evaluaciones con personas por canalizar'],
        'company' => ['1 texto nuevo de WhatsApp por aceptar', '3 textos nuevos de WhatsApp por aceptar'],
        'organization' => ['1 solicitud de alta por revisar', '3 solicitudes de alta por revisar'],
    ];
    tagPendingWork(pendingWorkSource($module, revealingRows(App\Modules\Tenancy\Support\PendingInbox::TOOLS[$module], $count)));

    expect(array_column(toolCard(GetMyPending::class, $this->scope)['rows'], 'title'))->toBe([$labels[$module][$count === 1 ? 0 : 1]]);
})->with(array_keys(App\Modules\Tenancy\Support\PendingInbox::TOOLS))->with([1, 3]);

it('never passes on a name, a complaint\'s title or the page of a row', function (): void {
    tagPendingWork(pendingWorkSource('complaints', revealingRows('complaints', 2)), pendingWorkSource('vacations', revealingRows('vacations', 1)));

    $answer = (string) resolve(GetMyPending::class, ['scope' => $this->scope])->handle(new Laravel\Ai\Tools\Request([]));

    expect($answer)->not->toContain('Mariana')->not->toContain('Acoso')->not->toContain('Apodaca')->not->toContain('/complaints/')->not->toContain('/vacations/')
        ->and(array_merge(...array_map(array_keys(...), toolCard(GetMyPending::class, $this->scope)['rows'])))->not->toContain('link');
});

it('says the person is up to date when what applies to them waits for nothing', function (): void {
    tagPendingWork(pendingWorkSource('vacations', []));

    $card = toolCard(GetMyPending::class, $this->scope);

    expect($card['rows'])->toBe([])
        ->and($card['note'])->toBe('Estás al día: nada espera por ti en tus herramientas.');
});

it('is empty for whoever no tool has anything for', function (): void {
    tagPendingWork(pendingWorkSource('vacations', revealingRows('vacations', 2), applies: false));

    $card = toolCard(GetMyPending::class, $this->scope);

    expect($card['rows'])->toBe([])
        ->and($card['link'])->toBeNull()
        ->and($card['note'])->toBe('Ninguna de tus herramientas tiene pendientes que te toque atender.');
});

it('does not answer for a scope of another company', function (): void {
    workIn(Tenant::factory()->create());

    toolCard(GetMyPending::class, $this->scope);
})->throws(App\Modules\Assistant\Exceptions\ScopeMismatch::class);
