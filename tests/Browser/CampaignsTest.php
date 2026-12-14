<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantMembership;
use App\Modules\Tenancy\Models\WorkCenter;

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

/** Signs in an hr of the company at /admin/acme and returns it. */
function campaignsCompany(): Tenant
{
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    TenantMembership::factory()->for($tenant)->for($user)->role(TenantRole::Hr)->create();
    test()->actingAs($user);

    return $tenant;
}

it('lists the work centers to evaluate before any evaluation', function (bool $dark, bool $mobile): void {
    $tenant = campaignsCompany();
    staffOf($tenant, WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']), 20);

    visitPage('campaigns/index', '/admin/acme/campaigns', $dark, $mobile)
        ->assertSee('Planta Norte')
        ->assertSee('Manufactura de autopartes')
        ->assertSee('20 personas')
        ->assertSee('I y II')
        ->assertSee('De 16 a 50')
        ->assertSee('Sin evaluar')
        ->assertSee('Qué guía aplica según el tamaño del centro')
        ->assertSee('Evaluar');
})->with($looks);

it('follows a running evaluation and the history from each work center', function (bool $dark, bool $mobile): void {
    Illuminate\Support\Facades\Notification::fake();
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    staffOf($tenant, $plant, 20);
    $this->post(route('tenant.campaigns.store', $tenant), ['work_center_id' => $plant->id]);
    $this->post(route('tenant.campaigns.launch', [$tenant, Campaign::query()->withoutGlobalScopes()->sole()->id]), ['closes_on' => now()->addWeeks(2)->toDateString()]);
    $warehouse = WorkCenter::factory()->for($tenant)->create(['name' => 'Almacén']);
    staffOf($tenant, $warehouse, 3);
    Campaign::factory()->closed()->create(['tenant_id' => $tenant->id, 'work_center_id' => $warehouse->id]);

    // It opens on the work centers; the closed evaluations are the Historial tab, never under up to 25 cards.
    visitPage('campaigns/index', '/admin/acme/campaigns', $dark, $mobile)
        ->assertSee('En curso')
        ->assertSee('0 de 20')
        ->assertSee('Ver avance')
        ->assertSee('Al día')
        ->assertSee('Ver resultados')
        ->assertSee('Historial')
        ->assertScript('document.querySelector("[aria-labelledby=history]") === null', true);
    visitPage('campaigns/index', '/admin/acme/campaigns?tab=history', $dark, $mobile)
        ->assertScript('document.querySelector("[aria-labelledby=history]")?.textContent.includes("Almacén") === true', true)
        ->assertDontSee('Ver avance');
})->with($looks);

it('opens the new evaluation on its own page, at its second step from a work center', function (bool $dark, bool $mobile): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    staffOf($tenant, $plant, 60);

    visitPage('campaigns/create', '/admin/acme/campaigns', $dark, $mobile, fn ($page) => $page
        ->click('a:has-text("Evaluar")')
        ->assertScript(pathBecomes('/admin/acme/campaigns/new'), true)
        ->assertQueryStringHas('work_center', $plant->id)
        ->assertSee('Nueva evaluación')
        ->assertSee('A quién se aplica la Guía III'));
})->with($looks);

it('shows the new evaluation page at its first step', function (bool $dark, bool $mobile): void {
    campaignsCompany();

    visitPage('campaigns/create', '/admin/acme/campaigns/new', $dark, $mobile)
        ->assertSee('Nueva evaluación')
        ->assertSee('Centro de trabajo')
        ->assertSee('Siguiente: guías y muestra');
})->with($looks);

it('sets both header actions on one row beside the sidebar, and stacks them whole on a phone', function (bool $dark): void {
    $tenant = campaignsCompany();
    staffOf($tenant, WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']), 20);
    $page = visitPage('campaigns/index', '/admin/acme/campaigns', $dark);
    // "row" when both actions share a row (tops within 2 px); "stacked" when each spans the whole header.
    $layout = <<<'JS'
        () => {
            const header = document.querySelector('header:has(h1)').getBoundingClientRect();
            const [trauma, evaluation] = ['Guía I por acontecimiento', 'Nueva evaluación'].map((name) => [...document.querySelectorAll('header:has(h1) a, header:has(h1) button')].find((action) => action.textContent === name).getBoundingClientRect());
            if (Math.abs(trauma.top - evaluation.top) <= 2) return 'row';
            return [trauma, evaluation].every((action) => Math.abs(action.width - header.width) <= 1) ? 'stacked' : 'ragged';
        }
        JS;

    foreach ([375 => 'stacked', 768 => 'row', 1024 => 'row', 1280 => 'row'] as $width => $expected) {
        resizeTo($page, $width)->assertScript($layout, $expected)->assertScript(spilledOut(), '');
    }
})->with(['light' => false, 'dark' => true]);

it('pages the evaluations and the work centers', function (): void {
    $tenant = campaignsCompany();

    foreach (range(1, 26) as $index) {
        WorkCenter::factory()->for($tenant)->create(['name' => sprintf('Centro %02d', $index)]);
    }

    visit('/admin/acme/campaigns')
        ->assertSee('Centro 25')
        ->assertDontSee('Centro 26')
        ->click('[aria-label="Páginas de centros de trabajo"] >> text=Siguientes')
        ->assertSee('Centro 26')
        ->assertQueryStringHas('centers', '2')
        ->assertNoJavaScriptErrors();
});

it('shows a sampled draft with who was drawn', function (bool $dark, bool $mobile): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    staffOf($tenant, $plant, female: 30, male: 30);
    $this->post(route('tenant.campaigns.store', $tenant), ['work_center_id' => $plant->id, 'population' => 'sample']);
    $campaign = Campaign::query()->withoutGlobalScopes()->sole();

    visitPage('campaigns/show', "/admin/acme/campaigns/{$campaign->id}", $dark, $mobile)
        ->assertSee('Planta Norte')
        ->assertSee('Borrador')
        ->assertSee('Muestra de 53: Mujeres 27 · Hombres 26')
        ->assertSee('Muestra sorteada (53)')
        ->assertSee('Página 1 de 3')
        // The number of the last step says what it is to a screen reader, and the steps that are ready say so.
        ->assertScript('document.body.textContent.includes("Paso 3") && document.body.textContent.includes("Listo: ")', true);
})->with($looks);

it('prepares an evaluation from the panel, reached from the sidebar', function (): void {
    $tenant = campaignsCompany();
    staffOf($tenant, WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']), 60);

    // Its family opens, then NOM-035 opens its submenu (Evaluaciones, Programas); its first page is the evaluations.
    visit('/admin/acme')
        ->click('[data-sidebar="sidebar"] >> text=Cumplimiento')
        ->click('NOM-035')
        ->assertScript(settled(), true)
        ->click('Evaluaciones')
        ->assertScript(pathBecomes('/admin/acme/campaigns'), true)
        ->assertPathIs('/admin/acme/campaigns')
        ->click('a:has-text("Evaluar")')
        ->assertSee('Planta Norte · 60 personas')
        ->assertSee('Con más de 50 personas aplican las Guías I y III.')
        ->assertSee('Muestra representativa · 53 personas')
        ->click('button:has-text("Siguiente: fecha y envío")')
        ->assertSee('Borrador de evaluación creado.')
        ->assertSee('Muestra sorteada (53)')
        ->assertNoJavaScriptErrors();

    expect(Campaign::query()->withoutGlobalScopes()->sole()->sample_size)->toBe(53);
});

it('chooses the work center in the new-evaluation assistant, and everyone instead of a sample', function (): void {
    $tenant = campaignsCompany();
    staffOf($tenant, WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']), 60);

    visit('/admin/acme/campaigns')
        ->click('Nueva evaluación')
        ->click('#evaluation-work-center')
        ->type('[role="combobox"][aria-controls="evaluation-work-center-options"]', 'norte')
        ->click('[role="option"]:has-text("Planta Norte")')
        ->click('button:has-text("Siguiente: guías y muestra")')
        ->assertSee('Planta Norte · 60 personas')
        ->click('Todas las personas · 60')
        ->click('button:has-text("Siguiente: fecha y envío")')
        ->assertSee('Borrador de evaluación creado.')
        ->assertNoJavaScriptErrors();

    expect(Campaign::query()->withoutGlobalScopes()->sole()->population->value)->toBe('all');
});

// H-04: the launch dialog counts only who has an email and says how many will not get the invitation.
it('says in the launch dialog how many people will not get the email', function (): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $people = staffOf($tenant, $plant, 17);
    $people->first()->forceFill(['email' => null])->save();
    $this->post(route('tenant.campaigns.store', $tenant), ['work_center_id' => $plant->id]);
    $campaign = Campaign::query()->withoutGlobalScopes()->sole();

    visit("/admin/acme/campaigns/{$campaign->id}")
        ->assertSee('1 persona no tiene correo ni celular.')
        ->click('Lanzar e invitar a 16 personas')
        ->assertSeeIn('[role="dialog"]', 'Se enviarán 16 correos hoy. 1 persona no lo recibirá por no tener correo ni celular: agrégalo en Empleados.')
        ->assertNoJavaScriptErrors();
});

// At 375 px the notice's sentence keeps a readable width (160 px beside its icon, which never takes a row of its own): its button
// goes under it instead of squeezing it a word per line.
it('keeps the notice of who has no contact readable on a phone', function (): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    staffOf($tenant, $plant, 3)->first()->forceFill(['email' => null, 'mobile' => null])->save();
    $this->post(route('tenant.campaigns.store', $tenant), ['work_center_id' => $plant->id]);
    $campaign = Campaign::query()->withoutGlobalScopes()->sole();

    visitPage('campaigns/show', "/admin/acme/campaigns/{$campaign->id}", mobile: true)
        ->assertScript('() => document.querySelector(\'[data-slot="notice-text"]\').getBoundingClientRect().width >= 160', true);
});

// With WhatsApp on, the draft and the launch dialog say through which channel each person is reached, never «correo» for all.
it('says by channel how the draft reaches people when the company writes by WhatsApp', function (): void {
    config(['whatsapp.enabled' => true, 'whatsapp.paused' => false, 'messaging.recipient_keys' => [1 => base64_encode('a-key')]]);
    $tenant = campaignsCompany();
    Database\Factories\Tenancy\TenantChannelFactory::new()->for($tenant)->whatsAppEnabled()->create(['preference' => 1]);
    Database\Factories\Tenancy\TenantChannelFactory::new()->for($tenant)->create(['channel' => 'mail', 'preference' => 2]);
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $people = staffOf($tenant, $plant, 3)->values();
    $people[0]->forceFill(['email' => null, 'mobile' => '+528186875700'])->save();
    $people[1]->forceFill(['mobile' => null])->save();
    $people[2]->forceFill(['email' => null, 'mobile' => null])->save();
    $this->post(route('tenant.campaigns.store', $tenant), ['work_center_id' => $plant->id]);
    $campaign = Campaign::query()->withoutGlobalScopes()->sole();

    visit("/admin/acme/campaigns/{$campaign->id}")
        ->assertSee('1 persona no tiene correo ni celular.')
        ->assertScript('() => [...document.querySelectorAll(\'[data-test="contact-channels"] > div\')].map((row) => row.innerText.replace(/\\s+/g, " ").trim()).join("|")', 'Correo 1 persona|WhatsApp 1 persona')
        ->click('Lanzar e invitar a 2 personas')
        ->assertSeeIn('[role="dialog"]', 'Se enviarán 1 correo y 1 WhatsApp hoy. 1 persona no lo recibirá por no tener correo ni celular: agrégalo en Empleados.')
        ->assertNoJavaScriptErrors();
});

// «Lanzar e invitar» grows into its dialog in one view transition (decisión del dueño): the button holds the shared name
// as it is photographed, the dialog takes it, and the page is marked only while it runs.
it('grows the launch button into its dialog, and opens it plainly with reduced motion', function (): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    staffOf($tenant, $plant, 2);
    $this->post(route('tenant.campaigns.store', $tenant), ['work_center_id' => $plant->id]);
    $campaign = Campaign::query()->withoutGlobalScopes()->sole();
    $watch = <<<'JS'
        () => {
            window.morphs = [];
            const start = document.startViewTransition.bind(document);
            document.startViewTransition = (update) => {
                window.morphs.push([document.documentElement.dataset.morph, getComputedStyle(document.querySelector('[data-morph-target]')).viewTransitionName]);
                const transition = start(update);
                transition.finished.then(() => setTimeout(() => window.morphs.push(document.documentElement.dataset.morph === undefined)));
                return transition;
            };
            return true;
        }
        JS;

    visit("/admin/acme/campaigns/{$campaign->id}")
        ->assertScript($watch, true)
        ->click('Lanzar e invitar a 2 personas')
        ->assertSeeIn('[role="dialog"]', '¿Lanzar la evaluación?')
        ->assertScript('() => new Promise((resolve) => setTimeout(() => resolve(JSON.stringify(window.morphs)), 600))', '[["","launch"],true]')
        ->assertScript('() => document.querySelector("[data-morph-target]") === null', true)
        ->assertNoJavaScriptErrors();

    visit("/admin/acme/campaigns/{$campaign->id}", ['reducedMotion' => 'reduce'])
        ->assertScript($watch, true)
        ->click('Lanzar e invitar a 2 personas')
        ->assertSeeIn('[role="dialog"]', '¿Lanzar la evaluación?')
        ->assertScript('() => JSON.stringify(window.morphs)', '[]')
        ->assertNoJavaScriptErrors();
});

it('highlights the figures of the launch dialog: the emails that go and the people with none', function (): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $people = staffOf($tenant, $plant, 18);
    $people->first()->forceFill(['email' => null])->save();
    $people->last()->forceFill(['email' => null])->save();
    $this->post(route('tenant.campaigns.store', $tenant), ['work_center_id' => $plant->id]);
    $campaign = Campaign::query()->withoutGlobalScopes()->sole();

    visit("/admin/acme/campaigns/{$campaign->id}")
        ->click('Lanzar e invitar a 16 personas')
        ->assertScript('() => [...document.querySelectorAll(\'[role="dialog"] [data-test="launch-figures"] > div\')].map((box) => box.innerText.replace(/\\s+/g, " ").trim()).join("|")', '16 correos|2 sin contacto')
        // The figures are big, not running text.
        ->assertScript('() => parseFloat(getComputedStyle(document.querySelector(\'[data-test="launch-figures"] p:first-child\')).fontSize) >= 24', true);
});

it('keeps the checkbox of the close dialog 16 px away from its text', function (): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    staffOf($tenant, $plant, female: 60);
    Illuminate\Support\Facades\Notification::fake();
    $this->post(route('tenant.campaigns.store', $tenant), ['work_center_id' => $plant->id, 'population' => 'sample']);
    $campaign = Campaign::query()->withoutGlobalScopes()->sole();
    $this->post(route('tenant.campaigns.launch', [$tenant, $campaign->id]), ['closes_on' => now()->addWeek()->toDateString()]);

    visit("/admin/acme/campaigns/{$campaign->id}")
        ->click('[aria-label="Más acciones"]')
        ->click('[role="menuitem"]:has-text("Cerrar evaluación")')
        ->assertSee('Entiendo y quiero cerrar así')
        ->assertScript('() => { const box = document.querySelector(\'#acknowledged-shortfall\').getBoundingClientRect(); const label = document.querySelector(\'label[for="acknowledged-shortfall"]\').getBoundingClientRect(); return Math.round(label.left - box.right); }', 16);
});

it('launches a draft with the deadline suggested, inviting everyone by email', function (): void {
    Illuminate\Support\Facades\Notification::fake();
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    staffOf($tenant, $plant, 20);
    $this->post(route('tenant.campaigns.store', $tenant), ['work_center_id' => $plant->id]);
    $campaign = Campaign::query()->withoutGlobalScopes()->sole();

    visit("/admin/acme/campaigns/{$campaign->id}")
        ->assertSee('Último día para contestar')
        ->assertSee('Así le llega a cada persona')
        ->assertSeeIn('[aria-label="Así le llega a cada persona"]', 'sí lleva su nombre')
        ->click('Lanzar e invitar a 20 personas')
        ->assertSee('Se enviarán 20 correos hoy.')
        ->assertSee('Solo recibe la evaluación quien está en Empleados')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertSee('Evaluación lanzada. Las invitaciones van en camino.')
        ->assertSee('En curso')
        ->assertSee('0 de 20')
        ->assertDontSee('Último día para contestar')
        ->assertNoJavaScriptErrors();

    Illuminate\Support\Facades\Notification::assertSentOnDemandTimes(App\Modules\Campaigns\Notifications\SurveyInvitation::class, 20);
});

it('keeps the evaluation a draft until the launch is confirmed', function (): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    staffOf($tenant, $plant, 20);
    Illuminate\Support\Facades\Notification::fake();
    $this->post(route('tenant.campaigns.store', $tenant), ['work_center_id' => $plant->id]);
    $campaign = Campaign::query()->withoutGlobalScopes()->sole();

    visit("/admin/acme/campaigns/{$campaign->id}")
        ->click('Lanzar e invitar a 20 personas')
        ->assertSee('¿Lanzar la evaluación?')
        ->click('Cancelar')
        ->assertNoJavaScriptErrors();

    expect($campaign->refresh()->status->value)->toBe('draft');
    Illuminate\Support\Facades\Notification::assertNothingSent();
});

it('holds a second reminder back and says when the last one went out', function (): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    staffOf($tenant, $plant, 20);
    Illuminate\Support\Facades\Notification::fake();
    $this->post(route('tenant.campaigns.store', $tenant), ['work_center_id' => $plant->id]);
    $campaign = Campaign::query()->withoutGlobalScopes()->sole();
    $this->post(route('tenant.campaigns.launch', [$tenant, $campaign->id]), ['closes_on' => now()->addWeek()->toDateString()]);

    visit("/admin/acme/campaigns/{$campaign->id}")
        ->click('Recordar a 20')
        ->assertSee('Aún no has enviado ningún recordatorio.')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertSee('Enlace reenviado a 20 personas.')
        ->click('Recordar a 20')
        ->assertSee('Podrás enviar otro en 12 horas.')
        ->assertScript("document.querySelector('[role=\"dialog\"] button[type=\"submit\"]').disabled", true)
        ->assertNoJavaScriptErrors();
});

it('follows a launched evaluation: answers per guide, the sample and who answered', function (bool $dark, bool $mobile): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    staffOf($tenant, $plant, female: 30, male: 30);
    Illuminate\Support\Facades\Notification::fake();
    $this->post(route('tenant.campaigns.store', $tenant), ['work_center_id' => $plant->id, 'population' => 'sample']);
    $campaign = Campaign::query()->withoutGlobalScopes()->sole();
    $this->post(route('tenant.campaigns.launch', [$tenant, $campaign->id]), ['closes_on' => now()->addWeek()->toDateString()]);
    App\Modules\Campaigns\Models\ParticipantInstrument::query()->withoutGlobalScopes()->where('instrument', 'nom035.guide-iii')->limit(10)->update(['status' => 'completed', 'completed_at' => now()]);

    visitPage('campaigns/show', "/admin/acme/campaigns/{$campaign->id}", $dark, $mobile)
        ->assertSee('En curso')
        ->assertSee('Faltan 43 respuestas para el mínimo de la muestra')
        ->assertSee('10 de 53')
        ->assertSee('43 pendientes')
        ->assertSee('Participación por área')
        ->assertSeeIn('[aria-label="Situación de las personas"] [aria-current="page"]', 'Pendientes')
        ->assertSeeIn('[aria-label="Situación de las personas"] [aria-current="page"]', '43')
        ->assertSee('Página 1 de 2');
})->with($looks);

it('narrows who answered a guide and searches them by name', function (): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $people = staffOf($tenant, $plant, female: 30)->values();
    $people[0]->update(['name' => 'Zoila Contreras', 'area_id' => App\Modules\Organization\Models\Area::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Calidad'])->id]);
    Illuminate\Support\Facades\Notification::fake();
    $this->post(route('tenant.campaigns.store', $tenant), ['work_center_id' => $plant->id]);
    $campaign = Campaign::query()->withoutGlobalScopes()->sole();
    $this->post(route('tenant.campaigns.launch', [$tenant, $campaign->id]), ['closes_on' => now()->addWeek()->toDateString()]);
    $zoila = App\Modules\Campaigns\Models\Participant::query()->withoutGlobalScopes()->where('employee_id', $people[0]->id)->sole();
    App\Modules\Campaigns\Models\ParticipantInstrument::query()->withoutGlobalScopes()->where('participant_id', $zoila->id)->update(['status' => 'completed', 'completed_at' => now()]);

    visit("/admin/acme/campaigns/{$campaign->id}")
        ->assertSeeIn('[aria-label="Situación de las personas"] [aria-current="page"]', '29')
        ->assertDontSee('Zoila Contreras')
        ->click('[aria-label="Situación de las personas"] >> text=Contestaron')
        ->assertSeeIn('[aria-label="Situación de las personas"] [aria-current="page"]', '1')
        ->assertSee('Zoila Contreras')
        ->click('[aria-label="Situación de las personas"] >> text=Todas')
        ->assertSeeIn('[aria-label="Situación de las personas"] [aria-current="page"]', '30')
        ->click('#filter-area')
        ->type('[role="combobox"][aria-controls="filter-area-options"]', 'cali')
        ->assertSeeIn('#filter-area-options', 'Calidad')
        ->keys('[role="combobox"][aria-controls="filter-area-options"]', 'Enter')
        ->assertQueryStringHas('area')
        ->assertSee('Zoila Contreras')
        ->type('[aria-label="Buscar por nombre, correo o número"]', 'zoila')
        ->assertQueryStringHas('q', 'zoila')
        ->assertSee('Zoila Contreras')
        ->assertNoJavaScriptErrors();
});

it('shows how the sending of the links goes until it ends, and offers to resend to whom it failed', function (bool $dark, bool $mobile): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $campaign = Campaign::factory()->active()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'invitation_batch' => 'a31a4b00-0000-4000-8000-000000000002']);

    foreach (['sent', 'sent', 'failed', 'queued'] as $status) {
        $participant = App\Modules\Campaigns\Models\Participant::factory()->create(['campaign_id' => $campaign->id, 'invitation_batch' => $campaign->invitation_batch, 'invitation_status' => $status]);
        App\Modules\Campaigns\Models\ParticipantInstrument::factory()->create(['participant_id' => $participant->id, 'instrument' => 'nom035.guide-ii']);
    }

    $page = visitPage('campaigns/show', "/admin/acme/campaigns/{$campaign->id}", $dark, $mobile)
        ->assertSee('Enviando invitaciones · 3 de 4')
        ->assertSee('No se pudo enviar el enlace a 1 persona.');

    App\Modules\Campaigns\Models\Participant::query()->withoutGlobalScopes()->where('invitation_status', 'queued')->update(['invitation_status' => 'sent']);

    // The page polls every 3 seconds: the assertion retries until a poll brings the finished sending, up to the browser timeout.
    $page->assertDontSee('Enviando invitaciones');
})->with($looks);

it('shows in the list of people the channel each link went through', function (): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $campaign = Campaign::factory()->active()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'instruments' => ['nom035.guide-i']]);

    foreach (['whatsapp', 'mail'] as $channel) {
        $participant = App\Modules\Campaigns\Models\Participant::factory()->create(['campaign_id' => $campaign->id, 'invited_via' => $channel]);
        App\Modules\Campaigns\Models\ParticipantInstrument::factory()->create(['participant_id' => $participant->id, 'instrument' => 'nom035.guide-i']);
    }

    visit("/admin/acme/campaigns/{$campaign->id}?status=all")
        ->assertScript('() => [...document.querySelectorAll(\'[data-test="person-channel"]\')].map((cell) => cell.innerText.trim()).toSorted().join("|")', 'Correo|WhatsApp')
        ->assertNoJavaScriptErrors();
});

it('sends the link again only to whom it failed', function (): void {
    Illuminate\Support\Facades\Notification::fake();
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $campaign = Campaign::factory()->active()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);

    foreach (['sent', 'failed', 'failed'] as $status) {
        $participant = App\Modules\Campaigns\Models\Participant::factory()->create(['campaign_id' => $campaign->id, 'invitation_status' => $status]);
        App\Modules\Campaigns\Models\ParticipantInstrument::factory()->create(['participant_id' => $participant->id, 'instrument' => 'nom035.guide-ii']);
    }

    visit("/admin/acme/campaigns/{$campaign->id}")
        ->click('Ver y reenviar')
        ->assertSeeIn('[aria-label="Situación de las personas"] [aria-current="page"]', 'Envío fallido')
        ->assertSee('2 personas en esta lista')
        ->click('Enviar recordatorio')
        ->click('Reenviar enlaces')
        ->assertSee('Enlace reenviado a 2 personas.')
        ->assertNoJavaScriptErrors();

    Illuminate\Support\Facades\Notification::assertSentOnDemandTimes(App\Modules\Campaigns\Notifications\SurveyInvitation::class, 2);
});

it('sends links again, invites a newcomer and draws replacements from the evaluation page', function (): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    staffOf($tenant, $plant, female: 30, male: 30);
    Illuminate\Support\Facades\Notification::fake();
    $this->post(route('tenant.campaigns.store', $tenant), ['work_center_id' => $plant->id, 'population' => 'sample']);
    $campaign = Campaign::query()->withoutGlobalScopes()->sole();
    $this->post(route('tenant.campaigns.launch', [$tenant, $campaign->id]), ['closes_on' => now()->addWeek()->toDateString()]);
    staffOf($tenant, $plant, female: 1);

    visit("/admin/acme/campaigns/{$campaign->id}")
        ->click('Recordar a 53')
        ->assertSee('Es el mismo de antes: el que ya tienen sigue sirviendo.')
        ->click('Reenviar enlaces')
        ->assertSee('Enlace reenviado a 53 personas.')
        ->click('[aria-label="Más acciones"]')
        ->click('[role="menuitem"]:has-text("Invitar a quien falte")')
        // Nothing goes out before confirming: it says who gets a link.
        ->assertSee('¿Invitar a quien falte?')
        ->assertSee('quienes entraron al centro de trabajo después del lanzamiento')
        ->assertSeeIn('[role=dialog]', 'Se enviará un enlace a 1 persona.')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Se invitó a 1 persona.')
        // Once everyone has their link, there is nobody left to invite.
        ->click('[aria-label="Más acciones"]')
        ->click('[role="menuitem"]:has-text("Invitar a quien falte")')
        ->assertSeeIn('[role=dialog]', 'No falta nadie por invitar.')
        ->assertScript('document.querySelector("[role=dialog] button[type=submit]").disabled', true)
        ->click('[role=dialog] button:has-text("Cancelar")')
        ->assertSeeIn('[aria-label="Situación de las personas"] [aria-current="page"]', '53')
        ->click('[aria-label="Más acciones"]')
        ->click('[role="menuitem"]:has-text("Sortear reemplazos")')
        ->assertSee('del mismo género de quienes no contestarán')
        ->assertSee('¿De qué género son quienes no contestarán?')
        ->click('Hombres')
        ->clear('#replacements-count')
        ->type('#replacements-count', '2')
        ->click('Sortear e invitar')
        ->assertSee('Se sortearon 2 personas más para la muestra.')
        ->assertNoJavaScriptErrors();

    expect(App\Modules\Campaigns\Models\Participant::query()->withoutGlobalScopes()->where('in_sample', true)->count())->toBe(55);
});

it('extends the deadline and closes the evaluation, warning when the sample is short', function (): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    staffOf($tenant, $plant, female: 60);
    Illuminate\Support\Facades\Notification::fake();
    $this->post(route('tenant.campaigns.store', $tenant), ['work_center_id' => $plant->id, 'population' => 'sample']);
    $campaign = Campaign::query()->withoutGlobalScopes()->sole();
    $this->post(route('tenant.campaigns.launch', [$tenant, $campaign->id]), ['closes_on' => now()->addWeek()->toDateString()]);

    visit("/admin/acme/campaigns/{$campaign->id}")
        ->click('Extender fecha')
        ->assertSee('Ahora cierra el '.App\Modules\Campaigns\Support\CampaignClock::day(now()->addWeek(), isDate: true).'.')
        ->assertDontSee('Hoy cierra el')
        ->click('Cancelar')
        ->click('[aria-label="Más acciones"]')
        ->click('[role="menuitem"]:has-text("Cerrar evaluación")')
        ->assertSee('Faltan 53 respuestas para el mínimo de la muestra que pide la norma.')
        ->assertSee('La norma pide las guías a todas las personas del centro.')
        ->assertScript("document.querySelector('[role=\"dialog\"] button[type=\"submit\"]').disabled", true)
        ->click('#acknowledged-shortfall')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertSee('Evaluación cerrada. Los enlaces ya no funcionan.')
        ->assertSee('Cerrada')
        ->assertSee('Historial')
        ->assertDontSee('Recordar a 60')
        ->assertNoJavaScriptErrors();

    expect($campaign->refresh()->status->value)->toBe('closed');
});

it('shows a closed evaluation: how many answered, the Guía I channeling and its history', function (bool $dark, bool $mobile): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $campaign = Campaign::factory()->closed()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);

    foreach (['completed', 'completed', 'pending'] as $status) {
        $participant = App\Modules\Campaigns\Models\Participant::factory()->create(['campaign_id' => $campaign->id]);
        App\Modules\Campaigns\Models\ParticipantInstrument::factory()->create(['participant_id' => $participant->id, 'instrument' => 'nom035.guide-ii', 'status' => $status, 'completed_at' => $status === 'completed' ? now() : null]);
    }

    visitPage('campaigns/show', "/admin/acme/campaigns/{$campaign->id}", $dark, $mobile)
        ->assertSee('Cerrada')
        ->assertSee('Participación final · Guía II')
        ->assertSee('67 %')
        ->assertSee('Ver canalización')
        ->assertSee('Siguiente evaluación')
        ->assertSee('Informe 7.7');
})->with($looks);

it('applies Guía I to the people of an event', function (bool $dark, bool $mobile): void {
    Illuminate\Support\Facades\Notification::fake();
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $people = staffOf($tenant, $plant, 3)->values();
    $people[0]->update(['name' => 'Ana López']);

    visitPage('campaigns/trauma', "/admin/acme/campaigns/trauma?work_center={$plant->id}", $dark, $mobile)
        ->assertSee('trayecto directo')
        ->assertSee('Qué pasa después')
        ->assertSee('Solo personas de Planta Norte.')
        ->assertSee('Ana López');
})->with($looks);

it('arrives with the person of a traumatic-event notice already ticked', function (): void {
    Illuminate\Support\Facades\Notification::fake();
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $people = staffOf($tenant, $plant, 3)->values();
    $people[0]->update(['name' => 'Ana López']);

    visit("/admin/acme/campaigns/trauma?work_center={$plant->id}&employee={$people[0]->id}")
        ->assertSee('(1 elegidas)')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('keeps who was ticked across pages and searches, and ticks everyone a search found', function (): void {
    Illuminate\Support\Facades\Notification::fake();
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $people = staffOf($tenant, $plant, 30)->values();
    $people[0]->update(['name' => 'Aarón Abad']);
    $people[1]->update(['name' => 'Zacarías Qwértyz']);
    $people[2]->update(['name' => 'Zoé Qwértyz']);

    visit("/admin/acme/campaigns/trauma?work_center={$plant->id}")
        ->click('Aarón Abad')
        ->assertSee('(1 elegidas)')
        ->click('Siguientes')
        ->assertSee('Página 2 de 2')
        ->assertSee('(1 elegidas)')
        ->type('[aria-label="Buscar por nombre, correo o número"]', 'qwertyz')
        ->assertSee('Elegir a las 2 encontradas')
        ->click('Elegir a las 2 encontradas')
        ->assertSee('(3 elegidas)')
        ->assertSee('+2 más')
        ->assertSee('Enviar Guía I a 3 personas')
        ->click('button:has-text("Enviar Guía I")')
        ->assertSee('Guía I enviada a las personas elegidas.')
        ->assertNoJavaScriptErrors();

    expect(App\Modules\Campaigns\Models\Participant::query()->withoutGlobalScopes()->pluck('employee_id')->sort()->values()->all())
        ->toBe(collect([$people[0]->id, $people[1]->id, $people[2]->id])->sort()->values()->all());
});

it('sends Guía I to the people ticked, from the NOM-035 page', function (): void {
    Illuminate\Support\Facades\Notification::fake();
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $people = staffOf($tenant, $plant, 3)->values();
    $people[0]->update(['name' => 'Ana López']);

    visit('/admin/acme/campaigns')
        ->click('Guía I por acontecimiento')
        ->click('#trauma-work-center')
        ->type('[role="combobox"][aria-controls="trauma-work-center-options"]', 'norte')
        ->assertSee('Planta Norte')
        ->keys('[role="combobox"][aria-controls="trauma-work-center-options"]', 'Enter')
        ->assertSee('Ana López')
        ->click('Ana López')
        ->assertSee('(1 elegidas)')
        ->click('button:has-text("Enviar Guía I")')
        ->assertSee('Guía I enviada a las personas elegidas.')
        ->assertSee('Guía I por acontecimiento')
        ->assertNoJavaScriptErrors();

    expect(App\Modules\Campaigns\Models\Participant::query()->withoutGlobalScopes()->sole()->employee_id)->toBe($people[0]->id);
});

it('shows the results of a closed evaluation by risk level, and filters them by area', function (bool $dark, bool $mobile): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $campaign = Campaign::factory()->closed()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);

    foreach (['Producción' => ['never', 6], 'Ventas' => ['always', 5]] as $name => [$value, $count]) {
        $area = App\Modules\Organization\Models\Area::factory()->create(['tenant_id' => $tenant->id, 'name' => $name]);
        App\Modules\Responses\Models\AnonymousResponse::factory()->count($count)->create(['campaign_id' => $campaign->id, 'area_id' => $area->id, 'answers' => nom035Answers('nom035.guide-ii', $value)]);
    }

    visitPage('results/show', "/admin/acme/campaigns/{$campaign->id}/results", $dark, $mobile)
        ->assertSee('Calificación final')
        ->assertSee('Liderazgo y relaciones en el trabajo')
        ->assertSee('Producción')
        ->assertSee('Qué pide la norma en cada nivel')
        ->assertSee('Guía I · acontecimientos traumáticos');
})->with($looks);

it('gives each question and each level of the norm room to read at every width', function (): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $campaign = Campaign::factory()->closed()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);
    App\Modules\Responses\Models\AnonymousResponse::factory()->count(6)->create(['campaign_id' => $campaign->id, 'answers' => nom035Answers('nom035.guide-ii', 'always')]);
    $page = visitPage('results/show', "/admin/acme/campaigns/{$campaign->id}/results");
    // The narrowest column of words among the questions and the levels' actions, in px.
    $narrowest = '() => Math.min(...Array.from(document.querySelectorAll(\'ol > li > p:first-child, dl dd\')).filter((text) => text.offsetWidth > 0).map((text) => text.getBoundingClientRect().width)) >= 240';

    foreach ([375, 768, 1024, 1280] as $width) {
        resizeTo($page, $width)->assertScript($narrowest);
    }
});

it('narrows the results to one area, and reaches them from the evaluation', function (): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $campaign = Campaign::factory()->closed()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);

    foreach (['Producción' => 6, 'Ventas' => 5] as $name => $count) {
        $area = App\Modules\Organization\Models\Area::factory()->create(['tenant_id' => $tenant->id, 'name' => $name]);
        App\Modules\Responses\Models\AnonymousResponse::factory()->count($count)->create(['campaign_id' => $campaign->id, 'area_id' => $area->id, 'answers' => nom035Answers('nom035.guide-ii')]);
    }

    visit("/admin/acme/campaigns/{$campaign->id}")
        ->click('Ver resultados')
        ->assertScript(pathBecomes("/admin/acme/campaigns/{$campaign->id}/results"), true)
        ->assertPathIs("/admin/acme/campaigns/{$campaign->id}/results")
        ->assertSee('Calificación final · Guía II')
        ->assertSee('de 11 cuestionarios')
        ->click('#results-area')
        ->click('[role="option"] >> text=Ventas')
        ->assertSee('Calificación final · Guía II · Ventas')
        ->assertSee('de 5 cuestionarios')
        ->assertQueryStringHas('area')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('lists who requires a clinical assessment after their Guía I, reached from the results', function (bool $dark, bool $mobile): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $campaign = Campaign::factory()->trauma()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);
    $person = staffOf($tenant, $plant, 1)->first();
    $person->update(['name' => 'Ana López']);
    App\Modules\Responses\Models\TraumaScreening::factory()->create(['campaign_id' => $campaign->id, 'employee_id' => $person->id, 'requires_clinical_assessment' => true]);

    visitPage('results/screenings', "/admin/acme/campaigns/{$campaign->id}/results", $dark, $mobile, fn ($page) => $page->click('Ver canalización'))
        ->assertSee('Canaliza a quien lo necesite')
        ->assertSee('Solo la ven quienes administran la empresa y Recursos Humanos.')
        ->assertSee('0 de 1 canalizada')
        ->assertSee('Ana López');
})->with($looks);

// Rediseño v2 (board V4-N035-Canalizacion): the person chosen open beside the list, with where to channel them, how to tell
// them and what to say.
it('shows the person to channel beside the list, with what to say, in both themes and on a phone', function (bool $dark, bool $mobile): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $campaign = Campaign::factory()->trauma()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);
    $person = staffOf($tenant, $plant, 1)->first();
    $person->update(['name' => 'Ana López']);
    App\Modules\Responses\Models\TraumaScreening::factory()->create(['campaign_id' => $campaign->id, 'employee_id' => $person->id, 'requires_clinical_assessment' => true]);

    visitPage('results/screenings', "/admin/acme/campaigns/{$campaign->id}/screenings", $dark, $mobile, fn ($page) => $page->click('IMSS'))
        ->assertSeeIn('[aria-labelledby="referral-person"]', 'Ana López')
        ->assertSee('¿A dónde la canalizas?')
        ->assertSee('Te proponemos acudir a tu Unidad de Medicina Familiar del IMSS')
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth');
})->with($looks);

it('puts the person to channel under the list below 1240 px, with every option and the date readable', function (int $width): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $campaign = Campaign::factory()->trauma()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);
    App\Modules\Responses\Models\TraumaScreening::factory()->create(['campaign_id' => $campaign->id, 'employee_id' => staffOf($tenant, $plant, 1)->first()->id, 'requires_clinical_assessment' => true]);

    $page = visit("/admin/acme/campaigns/{$campaign->id}/screenings")->assertSee('¿A dónde la canalizas?');

    resizeTo($page, $width)
        // No option is squeezed to a column of single words, and the date reads in its field.
        ->assertScript('() => [...document.querySelectorAll("[aria-labelledby=referral-person] fieldset label")].every((option) => option.getBoundingClientRect().width >= 220)', true)
        ->assertScript('() => { const field = document.querySelector("[aria-labelledby=referral-person] [data-slot=date-picker]"); return field.querySelector("span").getBoundingClientRect().height < field.getBoundingClientRect().height - 8; }', true);
})->with([1100, 1440]);

it('records where a person was channeled and how they were told, and moves them to the channeled', function (): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $campaign = Campaign::factory()->trauma()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);
    $person = staffOf($tenant, $plant, 1)->first();
    App\Modules\Responses\Models\TraumaScreening::factory()->create(['campaign_id' => $campaign->id, 'employee_id' => $person->id, 'requires_clinical_assessment' => true]);

    visit("/admin/acme/campaigns/{$campaign->id}/screenings")
        ->assertButtonDisabled('Registrar canalización')
        ->click('Apoyo psicológico externo')
        ->click('Aviso en su portal')
        ->assertSee('Le proponemos acudir al programa de apoyo psicológico')
        ->fill('#referral-note', 'Cita el lunes')
        ->click('Registrar canalización')
        ->assertSee('Canalización registrada.')
        ->assertSee('1 de 1 canalizada')
        ->assertSee('Guardar cambios')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect(App\Modules\Results\Models\ScreeningReferral::query()->withoutGlobalScopes()->sole())
        ->destination->value->toBe('external_psychological')
        ->told->value->toBe('portal')
        ->note->toBe('Cita el lunes');
});

// The message the person reads in their portal, as «usted».
it('shows the person the message of their company in their portal, in both themes and on a phone', function (bool $dark, bool $mobile): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $campaign = Campaign::factory()->trauma()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);
    $person = staffOf($tenant, $plant, 1)->first();
    App\Modules\Responses\Models\TraumaScreening::factory()->create(['campaign_id' => $campaign->id, 'employee_id' => $person->id, 'requires_clinical_assessment' => true]);
    App\Modules\Results\Models\ScreeningReferral::factory()->create(['tenant_id' => $tenant->id, 'campaign_id' => $campaign->id, 'employee_id' => $person->id, 'told' => 'portal']);
    workIn($tenant);
    Illuminate\Support\Facades\Auth::logout();
    Illuminate\Support\Facades\Notification::fake();
    // She enters with a link, and the message takes a recent proof first: a code by email (WorkerAccess).
    $reach = fn (Pest\Browser\Api\AwaitableWebpage $page): mixed => provedWithCode(enteringTo($person->id, 'Confirme que es usted')($page), 'Confidencial');

    visitPage('results/portal-support', route('portal.support.show', $tenant->slug, absolute: false), $dark, $mobile, $reach)
        ->assertSee('Le proponemos acudir a su Unidad de Medicina Familiar del IMSS')
        ->assertSee('Confidencial');
})->with($looks);

it('shows the 7.7 report of a closed evaluation, ready to print', function (bool $dark, bool $mobile): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $campaign = Campaign::factory()->closed()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);
    App\Modules\Responses\Models\AnonymousResponse::factory()->count(5)->create(['campaign_id' => $campaign->id, 'answers' => nom035Answers('nom035.guide-ii')]);

    visitPage('results/report', "/admin/acme/campaigns/{$campaign->id}/results", $dark, $mobile, fn ($page) => $page->click('Informe 7.7'))
        ->assertSee('Diagnóstico de factores de riesgo psicosocial')
        ->assertSee('Datos del centro de trabajo')
        ->assertSee('Pendiente de capturar')
        ->assertSee('Imprimir o guardar PDF');
})->with($looks);

it('completes the report with what HR writes', function (): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $campaign = Campaign::factory()->closed()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);

    visit("/admin/acme/campaigns/{$campaign->id}/report")
        ->click('Completar informe')
        ->fill('#report-conclusions', 'La mayoría queda en riesgo medio.')
        ->fill('#report-recommendations', 'Programa de intervención en carga de trabajo.')
        ->fill('#report-responsible_name', 'Dra. Laura Méndez')
        ->fill('#report-responsible_license', '12345678')
        ->press('Guardar')
        ->assertSee('Informe guardado.')
        ->assertSee('La mayoría queda en riesgo medio.')
        ->assertSee('Dra. Laura Méndez · Cédula profesional 12345678')
        // The day issued and the line for the signature are only for paper: they take no room on screen.
        ->assertScript("getComputedStyle(document.querySelector('[data-slot=\"report-signature\"]')).display", 'none')
        ->assertScript("document.querySelector('[data-slot=\"report-signature\"]').textContent.includes('Fecha de emisión: ')", true)
        ->assertDontSee('Pendiente de capturar')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

// Informe 7.7: the error of a field goes as soon as it is edited, not when the answer of the next save arrives.
it('clears the error of the license of the report as it is edited', function (): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $campaign = Campaign::factory()->closed()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);

    visit("/admin/acme/campaigns/{$campaign->id}/report")
        ->click('Completar informe')
        ->fill('#report-responsible_name', 'Dra. Laura Méndez')
        ->fill('#report-responsible_license', '123')
        ->press('Guardar')
        ->assertAttribute('#report-responsible_license', 'aria-invalid', 'true')
        ->fill('#report-responsible_license', '1234567')
        ->assertAttribute('#report-responsible_license', 'aria-invalid', 'false')
        ->assertNoJavaScriptErrors();
});

it('shares the report through a temporary link that opens with no account until it is revoked', function (): void {
    $tenant = campaignsCompany();
    $tenant->update(['trade_name' => 'Acme']);
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $campaign = Campaign::factory()->closed()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);

    $page = visit("/admin/acme/campaigns/{$campaign->id}/report")
        ->click('Compartir')
        ->click('#share-duration')
        ->click('[role="option"]:has-text("15 minutos")')
        ->press('Crear enlace')
        ->assertSee('Cópialo ahora: no se vuelve a mostrar.')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
    $link = $page->value('#report-link');

    expect($link)->toContain('/report/');

    openPath($page, parse_url($link, PHP_URL_PATH) ?: '')
        ->assertSee('Acme compartió este informe contigo')
        ->assertSee('Diagnóstico de factores de riesgo psicosocial');

    // The open links live in «Compartir», where they are made: not at the end of the report.
    $page = visit("/admin/acme/campaigns/{$campaign->id}/report")
        ->assertDontSee('Enlaces abiertos')
        ->click('Compartir')
        ->assertSee('Enlaces abiertos')
        ->click('[aria-label^="Revocar el enlace"]')
        // Nothing is revoked before confirming.
        ->assertSee('¿Revocar este enlace?')
        ->press('Cancelar')
        ->assertDontSee('Enlace revocado.')
        ->click('[aria-label^="Revocar el enlace"]')
        ->press('Revocar enlace')
        ->assertSee('Enlace revocado.')
        ->assertDontSee('Enlaces abiertos');
    openPath($page, parse_url($link, PHP_URL_PATH) ?: '')
        ->assertSee('Este enlace ya no está disponible');
});

it('opens a shared report, or says the link is no longer available', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme']);
    $campaign = Campaign::factory()->closed()->create(['tenant_id' => $tenant->id]);
    App\Modules\Results\Models\ReportShare::factory()->create(['campaign_id' => $campaign->id, 'token_hash' => hash('sha256', str_repeat('a', 64))]);

    // Finding 37: the common header of the reports by a link: a bar of 60 px (logo at the left, «Imprimir» at the right), the notice
    // of its validity beside its icon, the title first, the facts of the period in two columns and the tabs under them.
    visitPage('results/shared-report', '/report/'.str_repeat('a', 64), $dark, $mobile)
        ->assertSee('Acme compartió este informe contigo')
        ->assertSee('Vence el')
        ->assertSeeIn('[data-slot="report-link-bar"]', 'Imprimir')
        ->assertDontSee('Imprimir o guardar PDF')
        ->assertScript('() => Math.round(document.querySelector("[data-slot=report-link-bar]").getBoundingClientRect().height)', 60)
        ->assertScript('() => document.querySelector("[data-slot=report-link-notice] svg") !== null', true)
        ->assertScript('() => document.querySelector("h1").getBoundingClientRect().top < 300', true)
        ->assertScript('() => document.querySelectorAll("article header dl > div").length > 1 && document.querySelectorAll("article header dl > div")[0].getBoundingClientRect().top === document.querySelectorAll("article header dl > div")[1].getBoundingClientRect().top', true)
        ->assertPresent('nav[aria-label="Secciones del informe"]');
    visitPage('results/shared-report', '/report/'.str_repeat('b', 64), $dark, $mobile)
        ->assertSee('Este enlace ya no está disponible')
        ->assertDontSee('Acme');
})->with($looks);

it('opens the printed 7.7 report, in the panel and from a shared link, as sheets of their own with nothing the policy of the page blocks', function (): void {
    $tenant = campaignsCompany();
    $campaign = Campaign::factory()->closed()->create(['tenant_id' => $tenant->id, 'work_center_id' => WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte'])->id]);
    App\Modules\Responses\Models\AnonymousResponse::factory()->count(6)->create(['campaign_id' => $campaign->id, 'answers' => nom035Answers('nom035.guide-ii', 'always')]);
    App\Modules\Results\Models\ReportShare::factory()->create(['campaign_id' => $campaign->id, 'token_hash' => hash('sha256', str_repeat('a', 64))]);

    visit("/admin/acme/campaigns/{$campaign->id}/report/print")
        ->assertSee('Diagnóstico de factores de riesgo psicosocial')
        ->assertSee('Anexo B. Necesidad de acción por nivel')
        ->assertScript('() => document.querySelectorAll("svg.waffle rect").length', 6)
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
    visit('/report/'.str_repeat('a', 64).'/print')
        ->assertSee('Resumen ejecutivo')
        ->assertSee('Impreso desde un enlace que')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('offers no new date once the last day has passed, but still lets hr close it', function (): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $campaign = Campaign::factory()->active()->create([
        'tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'closes_on' => now()->subDays(2)->toDateString(),
    ]);

    visit("/admin/acme/campaigns/{$campaign->id}")
        ->assertDontSee('Extender fecha')
        ->click('[aria-label="Más acciones"]')
        ->assertSee('Cerrar evaluación')
        ->assertNoJavaScriptErrors();
});

it('gives each part of the 7.7 report the width of the phone to read', function (): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme']);
    $campaign = Campaign::factory()->closed()->create(['tenant_id' => $tenant->id]);
    App\Modules\Responses\Models\AnonymousResponse::factory()->count(6)->create(['campaign_id' => $campaign->id, 'answers' => nom035Answers('nom035.guide-ii', 'always')]);
    App\Modules\Results\Models\ReportShare::factory()->create(['campaign_id' => $campaign->id, 'token_hash' => hash('sha256', str_repeat('a', 64))]);
    // The narrowest text of the incises (7.7 a to h), in px: the code goes above it on a phone instead of beside it.
    $narrowest = '() => Math.min(...[...document.querySelectorAll("h3")].filter((title) => title.closest("div.grid")?.firstElementChild?.textContent.startsWith("7.7")).map((title) => title.parentElement.parentElement.getBoundingClientRect().width))';

    $page = visitPage('results/shared-report', '/report/'.str_repeat('a', 64), mobile: true);

    resizeTo($page, 375)->assertScript($narrowest.' >= 300')->assertScript(spilledOut(), '');
});

it('keeps the parts of the 7.7 report on one row of its bar, or leaves them out when they do not fit', function (): void {
    $tenant = campaignsCompany();
    $campaign = Campaign::factory()->closed()->create(['tenant_id' => $tenant->id, 'work_center_id' => WorkCenter::factory()->for($tenant)->create()->id]);
    App\Modules\Responses\Models\AnonymousResponse::factory()->count(5)->create(['campaign_id' => $campaign->id, 'answers' => nom035Answers('nom035.guide-ii')]);
    // The rows the shown links sit on: none when the list is left out, one when it fits; never two or three.
    $rows = '() => new Set([...document.querySelectorAll("nav[aria-label=\'Secciones del informe\'] a")].filter((link) => link.offsetParent !== null).map((link) => Math.round(link.getBoundingClientRect().top))).size <= 1';

    $page = visitPage('results/report', "/admin/acme/campaigns/{$campaign->id}/report");

    foreach ([800, 1024, 1100, 1280, 1440, 1600] as $width) {
        resizeTo($page, $width)->assertScript($rows, true);
    }
});

// H-10: the figures count up on screen, but paper must never carry a frame in the middle of the count.
it('prints the final figures of the report, not a frame of their count', function (): void {
    $tenant = campaignsCompany();
    $campaign = Campaign::factory()->closed()->create(['tenant_id' => $tenant->id, 'work_center_id' => WorkCenter::factory()->for($tenant)->create()->id]);
    App\Modules\Responses\Models\AnonymousResponse::factory()->count(5)->create(['campaign_id' => $campaign->id, 'answers' => nom035Answers('nom035.guide-ii', 'always')]);

    visit("/admin/acme/campaigns/{$campaign->id}/results")
        ->click('Informe 7.7')
        ->assertSee('Diagnóstico de factores de riesgo psicosocial')
        // While the figures count (CountingFigure), what a screen reader hears, and what paper prints, is already the final one.
        ->assertScript("[...document.querySelectorAll('p.tabular-nums .sr-only')].map((figure) => figure.textContent).join()", "0\u{00a0}%,100\u{00a0}%,100\u{00a0}%");
});

it('writes the summary figures of the report in the kpi step of KpiCard, still counting up', function (): void {
    $tenant = campaignsCompany();
    $campaign = Campaign::factory()->closed()->create(['tenant_id' => $tenant->id, 'work_center_id' => WorkCenter::factory()->for($tenant)->create()->id]);
    App\Modules\Responses\Models\AnonymousResponse::factory()->count(5)->create(['campaign_id' => $campaign->id, 'answers' => nom035Answers('nom035.guide-ii', 'always')]);

    visit("/admin/acme/campaigns/{$campaign->id}/results")
        ->click('Informe 7.7')
        ->assertSee('Diagnóstico de factores de riesgo psicosocial')
        ->assertScript(inKpiStep('p.tabular-nums'), true)
        ->assertScript(eventually("() => [...document.querySelectorAll('p.tabular-nums [aria-hidden]')].map((figure) => figure.innerText).join() === '0\u{00a0}%,100\u{00a0}%,100\u{00a0}%'"), true);
});

// H-10: with the print media on (no `beforeprint`), the final figures are in the page from the start.
it('has the final figures of the report in print without waiting for the count', function (): void {
    $tenant = campaignsCompany();
    $campaign = Campaign::factory()->closed()->create(['tenant_id' => $tenant->id, 'work_center_id' => WorkCenter::factory()->for($tenant)->create()->id]);
    App\Modules\Responses\Models\AnonymousResponse::factory()->count(5)->create(['campaign_id' => $campaign->id, 'answers' => nom035Answers('nom035.guide-ii', 'always')]);

    $page = visit("/admin/acme/campaigns/{$campaign->id}/results")
        ->assertScript('(() => { window.requestAnimationFrame = (callback) => setTimeout(() => callback(performance.now()), 60000); return true; })()', true)
        ->click('Informe 7.7')
        ->assertSee('Diagnóstico de factores de riesgo psicosocial');

    emulatePrint($page)->assertScript("[...document.querySelectorAll('p.tabular-nums')].map((figure) => figure.innerText).join()", "0\u{00a0}%,100\u{00a0}%,100\u{00a0}%");
});

// Rediseño v2 (C7): a list with nobody in its view says why, and «Nadie coincide» is kept for a search that found nobody.
it('tells an empty view of the people of an evaluation apart from a search that found nobody', function (): void {
    $tenant = campaignsCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    staffOf($tenant, $plant, female: 3);
    Illuminate\Support\Facades\Notification::fake();
    $this->post(route('tenant.campaigns.store', $tenant), ['work_center_id' => $plant->id]);
    $campaign = Campaign::query()->withoutGlobalScopes()->sole();
    $this->post(route('tenant.campaigns.launch', [$tenant, $campaign->id]), ['closes_on' => now()->addWeek()->toDateString()]);

    visit("/admin/acme/campaigns/{$campaign->id}?status=answered")
        ->assertSee('Nadie ha contestado todavía')
        ->assertDontSee('Nadie coincide')
        ->assertDontSee('Quitar filtros')
        ->assertNoJavaScriptErrors();

    // The search that found nobody offers to take it away, and keeps the view.
    visit("/admin/acme/campaigns/{$campaign->id}?q=Zeta")
        ->assertSee('Nadie coincide')
        ->click('Quitar filtros')
        ->assertSee('Planta Norte')
        ->assertDontSee('Nadie coincide')
        ->assertNoJavaScriptErrors();
});

it('tells a center with nobody to send the Guía I apart from a search that found nobody', function (): void {
    $tenant = campaignsCompany();
    $empty = WorkCenter::factory()->for($tenant)->create(['name' => 'Bodega Sur']);
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    staffOf($tenant, $plant, 3);

    visit("/admin/acme/campaigns/trauma?work_center={$empty->id}")
        ->assertSee('Nadie trabaja en Bodega Sur')
        ->assertDontSee('Nadie coincide')
        ->assertNoJavaScriptErrors();

    visit("/admin/acme/campaigns/trauma?work_center={$plant->id}&q=Zeta")
        ->assertSee('Nadie coincide con la búsqueda')
        ->assertNoJavaScriptErrors();
});
