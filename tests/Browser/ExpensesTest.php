<?php

declare(strict_types=1);

use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Queue;

// Light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

it('opens the Gastos panel on its empty state', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();

    visitPage('expenses/index', "{$url}/expenses", $dark, $mobile)
        ->assertPresent('h1:has-text("Gastos")')
        ->assertSeeIn('[data-slot="page-tabs"] [aria-current="page"]', 'Resumen')
        ->assertSee('Lo que se aprobó y se comprobó, por centro, área, persona, categoría y proyecto.')
        ->assertSee('Aún no hay solicitudes')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('shows what was approved and proven in the month, where, and line by line', function (bool $dark, bool $mobile): void {
    // Friday 20 November 2026: Ana's hotel of the 10th, reimbursed and accepted, in a category with a long name.
    $this->travelTo('2026-11-20 18:00:00');
    Queue::fake();
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    workIn($tenant);
    $ana = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ana Solís']);
    $hotel = ExpenseCategory::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Hospedaje en hoteles y posadas de carretera']);
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'amount_cents' => 4_200_50, 'created_at' => '2026-11-10 18:00:00']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $tenant->id, 'request_id' => $request->id, 'category_id' => $hotel->id, 'amount_cents' => 4_200_50, 'status' => LineStatus::Accepted]);

    visitPage('expenses/index', "{$url}/expenses", $dark, $mobile)
        // «Gastos» with its tabs, «Resumen» lit, and the period in words.
        ->assertPresent('h1:has-text("Gastos")')
        ->assertSeeIn('[data-slot="page-tabs"] [aria-current="page"]', 'Resumen')
        ->assertSee('Lo que se aprobó y se comprobó en noviembre de 2026, por centro, área, persona, categoría y proyecto.')
        ->assertSee('Aprobado')
        ->assertSee('Comprobado')
        ->assertSee('$4,200.50')
        // Four KPIs, each with its small chart; then where it was proven, by category, in one bar split to 100 %.
        ->assertSee('Anticipos entregados')
        ->assertSee('Vencidos')
        ->assertScript('() => document.querySelectorAll("section[aria-labelledby=expenses-spend] .card svg").length', 4)
        ->assertSee('Dónde se comprobó más')
        ->assertSee('Total comprobado')
        ->assertAttribute('section[aria-labelledby=expenses-groups] [role=img]', 'aria-label', 'Hospedaje en hoteles y posadas de carretera 100.0 %')
        ->assertSee('Para revisar')
        ->assertSee('Por centro, área, persona y proyecto')
        ->assertSee('Ana Solís')
        ->assertSee('Hospedaje')
        ->assertSee('Exportar CSV')
        // The invoices for accounting download with the same filters as the page.
        ->assertAttributeContains('a:has-text("Facturas para contabilidad")', 'href', '/expenses/invoices-export?')
        // The header of the lines says the currency; on a phone the table turns into cards without it, so the amount says it itself.
        ->assertScript('() => document.querySelector("section[aria-labelledby=expenses-lines] thead").textContent.includes("Monto (MXN)")', true)
        ->assertScript('() => document.querySelector("section[aria-labelledby=expenses-lines] tbody").innerText.includes("$4,200.50\u00a0MXN")', $mobile)
        // Every card of «Dónde se comprobó más» fits in the screen: a long name wraps, it never pushes the amount out.
        ->assertScript('() => [...document.querySelectorAll("section[aria-labelledby=expenses-groups] li")].every((row) => row.getBoundingClientRect().right <= document.querySelector("main").getBoundingClientRect().right)')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('reads the amounts of the lines to the right, 24 px from the edge, in the last column', function (): void {
    $this->travelTo('2026-11-20 18:00:00');
    Queue::fake();
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    workIn($tenant);
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => $tenant->id, 'created_at' => '2026-11-10 18:00:00']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $tenant->id, 'request_id' => $request->id, 'amount_cents' => 4_200_50, 'spent_on' => '2026-11-10', 'status' => LineStatus::Accepted]);

    resizeTo(visitPage('expenses/index', "{$url}/expenses"), 1350)
        ->assertScript(amountColumnAligned('section[aria-labelledby=expenses-lines]'), true)
        ->assertScript('() => [...document.querySelectorAll("section[aria-labelledby=expenses-lines] thead th")].at(-1).textContent', 'Monto (MXN)');
});

it('keeps a total in the millions inside its card, at every width', function (int $width): void {
    $this->travelTo('2026-11-20 18:00:00');
    Queue::fake();
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    workIn($tenant);
    $ana = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ana Solís']);
    $hotel = ExpenseCategory::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Hospedaje']);
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'amount_cents' => 4_951_473_56, 'created_at' => '2026-11-10 18:00:00']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $tenant->id, 'request_id' => $request->id, 'category_id' => $hotel->id, 'amount_cents' => 4_951_473_56, 'status' => LineStatus::Accepted]);

    visitPage('expenses/index', "{$url}/expenses")
        ->resize($width, 900)
        ->assertSee("\$4,951,473.56\u{A0}MXN")
        ->assertScript('() => [...document.querySelectorAll("section[aria-labelledby=expenses-spend] .card")].every((card) => card.scrollWidth <= card.clientWidth)')
        // The amount of each KPI stays on one line, its «MXN» beside it.
        ->assertScript('() => [...document.querySelectorAll("section[aria-labelledby=expenses-spend] .card p.tabular-nums")].every((amount) => amount.getClientRects().length === 1 && amount.getBoundingClientRect().height < 40)')
        // Nor does the card of the categories run over: its rows, the bar and the total stay inside.
        ->assertScript('() => { const card = document.querySelector("section[aria-labelledby=expenses-groups]"); return card.scrollWidth <= card.clientWidth && [...card.querySelectorAll("li")].every((row) => row.getBoundingClientRect().right <= card.getBoundingClientRect().right); }')
        ->assertNoJavaScriptErrors();
})->with([375, 768, 1024, 1350, 2000]);

it('says how many advances went past their date, and sends to resolve them', function (): void {
    $this->travelTo('2026-11-20 18:00:00');
    Queue::fake();
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    workIn($tenant);
    ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $tenant->id, 'amount_cents' => 3_000_00, 'released_cents' => 3_000_00, 'overdue_at' => '2026-11-19 18:00:00', 'created_at' => '2026-11-04 18:00:00']);

    visitPage('expenses/index', "{$url}/expenses")
        ->assertSee('1 anticipo pasó su fecha sin comprobar.')
        ->assertAttribute('[data-slot=notice] a', 'href', "{$url}/expenses/requests?tab=overdue")
        ->assertNoJavaScriptErrors();
});

it('keeps every filter inside its card, at every width', function (int $width): void {
    $this->travelTo('2026-11-20 18:00:00');
    Queue::fake();
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    workIn($tenant);
    ExpenseRequest::factory()->create(['tenant_id' => $tenant->id, 'created_at' => '2026-11-10 18:00:00']);

    visitPage('expenses/index', "{$url}/expenses")
        ->resize($width, 900)
        // Each field stays in its own cell of the grid: none runs over the card or into the field beside it.
        ->assertScript('() => [...document.querySelector("[role=search] > div").children].every((cell) => [...cell.querySelectorAll("button, input")].every((field) => field.getBoundingClientRect().right <= cell.getBoundingClientRect().right + 0.5))')
        ->assertNoJavaScriptErrors();
})->with([375, 768, 1024, 1350, 2000]);
