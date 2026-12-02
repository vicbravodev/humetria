<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Assistant\Support\AssistantScopeFactory;
use App\Modules\Assistant\Support\Readers\WhatsAppReader;
use App\Modules\Assistant\Tools\GetComplianceOverview;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Tenancy\TenantChannelFactory;
use Database\Factories\Tenancy\TenantNoticeTopicFactory;
use Database\Factories\WorkerAccess\NoticeMuteFactory;

mutates(WhatsAppReader::class);

/*
 * WhatsApp is something the company has (CLAUDE.md, «Humi está al corriente»): Humi tells the owner whether it is on, paused by
 * new words to accept, which topics go by mail only and how many people muted each topic; counts and states, never who.
 */

beforeEach(function (): void {
    config(['whatsapp.enabled' => true]);
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    $this->owner = ownerOf($this->tenant);
});

/** @return array<string, string>|null the WhatsApp line of the overview for `$user`, null when it is not told */
function whatsAppLine(Tenant $tenant, User $user): ?array
{
    workIn($tenant);
    $rows = toolCard(GetComplianceOverview::class, resolve(AssistantScopeFactory::class)->make($user))['rows'];

    return array_values(array_filter($rows, fn (array $row): bool => $row['key'] === 'whatsapp'))[0] ?? null;
}

it('tells the owner WhatsApp is off and everything goes by mail', function (): void {
    expect(whatsAppLine($this->tenant, $this->owner))->toMatchArray([
        'label' => 'WhatsApp',
        'state' => 'not_applicable',
        'stateLabel' => 'Informativo',
        'link' => '/admin/acme/channels',
        'summary' => 'WhatsApp está apagado: las invitaciones y los avisos salen solo por correo.',
    ]);
});

it('tells the owner WhatsApp is off while it is off for the whole platform, without asking to accept anything', function (): void {
    config(['whatsapp.enabled' => false]);
    TenantChannelFactory::new()->for($this->tenant)->whatsAppEnabled()->create(['consent_wording_version' => '2026-11-18']);

    expect(whatsAppLine($this->tenant, $this->owner)['summary'] ?? '')
        ->toBe('WhatsApp está apagado: las invitaciones y los avisos salen solo por correo.');
});

it('tells the owner WhatsApp is paused until the new words are accepted', function (): void {
    TenantChannelFactory::new()->for($this->tenant)->whatsAppEnabled()->create(['consent_wording_version' => '2026-11-18']);

    expect(whatsAppLine($this->tenant, $this->owner)['summary'] ?? '')
        ->toBe('WhatsApp está en pausa: acepta el texto nuevo en Canales; mientras, todo sale por correo.');
});

it('tells the owner WhatsApp is on, every topic goes by it and nobody muted one', function (): void {
    TenantChannelFactory::new()->for($this->tenant)->whatsAppEnabled()->create();

    expect(whatsAppLine($this->tenant, $this->owner)['summary'] ?? '')
        ->toBe('WhatsApp está encendido con el texto vigente. Todos los temas de avisos van también por WhatsApp. Nadie ha apagado un tema por WhatsApp.');
});

it('tells the owner which topics go by mail only and how many people muted each, never who', function (): void {
    TenantChannelFactory::new()->for($this->tenant)->whatsAppEnabled()->create();
    TenantNoticeTopicFactory::new()->create(['tenant_id' => $this->tenant->id, 'topic' => NoticeTopic::Expenses, 'whatsapp_enabled' => false]);
    TenantNoticeTopicFactory::new()->create(['tenant_id' => $this->tenant->id, 'topic' => NoticeTopic::Recruitment, 'whatsapp_enabled' => false, 'person_can_mute' => false]);
    $ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Ruiz', 'mobile' => '+525512345678']);
    NoticeMuteFactory::new()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $ana->id, 'topic' => NoticeTopic::Attendance]);
    NoticeMuteFactory::new()->create(['tenant_id' => $this->tenant->id, 'topic' => NoticeTopic::Attendance]);
    NoticeMuteFactory::new()->create(['tenant_id' => $this->tenant->id, 'topic' => NoticeTopic::Leave]);
    NoticeMuteFactory::new()->create(['topic' => NoticeTopic::Leave]);

    expect(whatsAppLine($this->tenant, $this->owner)['summary'] ?? '')
        ->toBe('WhatsApp está encendido con el texto vigente. Van solo por correo: Gastos y Reclutamiento (candidatos). Personas que apagaron un tema por WhatsApp: Asistencia 2, Vacaciones 1.')
        ->not->toContain('Ana')
        ->not->toContain('5512345678');
});

it('tells only the owner, who is the one that can change it', function (TenantRole $role): void {
    expect(whatsAppLine($this->tenant, memberOf($this->tenant, $role)))->toBeNull();
})->with([TenantRole::Hr, TenantRole::Viewer]);
