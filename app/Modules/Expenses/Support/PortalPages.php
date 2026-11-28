<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Contracts\Roster;
use App\Support\Mxn;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * What «Mis gastos» shows a person in their portal: only what is theirs. Amounts as the form writes them («4200.50»).
 */
final readonly class PortalPages
{
    public const int PER_PAGE = 10;

    public function __construct(private Roster $roster) {}

    /**
     * Their requests, the newest first, how many of their team wait for them, and the categories and projects in use to ask
     * for another.
     *
     * @return array{today: string, teamPending: int, requests: LengthAwarePaginator<int, array{id: string, kind: string, kindLabel: string, startsOn: string, endsOn: string, amount: string, status: string, statusLabel: string}>, categories: list<array{id: string, name: string}>, projects: list<array{id: string, name: string}>}
     */
    public function index(string $employeeId): array
    {
        $requests = ExpenseRequest::withWaitingOnThePerson(ExpenseRequest::query()->where('employee_id', $employeeId))->orderByDesc('created_at')->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString();

        return [
            'today' => CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString(),
            'teamPending' => PortalTeamPages::pendingFor($employeeId),
            'requests' => $requests->through(fn (ExpenseRequest $request): array => [
                'id' => $request->id,
                'kind' => $request->kind->value,
                'kindLabel' => $request->kind->label(),
                'startsOn' => $request->starts_on->toDateString(),
                'endsOn' => $request->ends_on->toDateString(),
                'amount' => Mxn::plain($request->amount_cents),
                'status' => $request->status->value,
                'statusLabel' => $request->statusLabel(),
            ]),
            'categories' => self::categories(),
            'projects' => array_values(ExpenseProject::query()->whereNull('archived_at')->orderBy('name')->orderBy('id')->get(['id', 'name'])->map(fn (ExpenseProject $project): array => ['id' => $project->id, 'name' => $project->name])->all()),
        ];
    }

    /**
     * One request of the person, with its lines and who has it; one that is not theirs does not exist. A line says what
     * proves it (a PDF, a photo), never where its files are. It says what the person may do with it now: prove the advance
     * whose money was given (with the categories to choose and today, the last day what was spent can say), send that
     * proof once it has something, and cancel it while it waits or once a receipt was rejected; and what is to be returned.
     *
     * @return array{request: array{id: string, kind: string, kindLabel: string, status: string, statusLabel: string, reason: string, project: string|null, startsOn: string, endsOn: string, amount: string, approver: string|null, returned: string|null, released: string|null, proofDueOn: string|null, overdue: bool}, lines: list<array{id: string, phase: string, status: string, rejectionReason: string|null, category: string, amount: string, accepted: string|null, exceedsPolicy: bool, spentOn: string|null, description: string|null, receipts: list<string>, deductible: bool, sat: string|null, invoiceTotal: string|null, invoice?: array{issuer: string|null, rfc: string, uuid: string, total: string}|null}>, canAddProof: bool, canSubmitProof: bool, canCancel: bool, today: string, categories: list<array{id: string, name: string}>}
     */
    public function request(string $employeeId, string $requestId): array
    {
        // Whether it waits on the person comes with it: «Vencido» and `overdue` read it without asking again.
        $request = ExpenseRequest::withWaitingOnThePerson(ExpenseRequest::query()->where('employee_id', $employeeId))->findOrFail($requestId);
        $project = $request->project_id === null ? null : ExpenseProject::query()->whereKey($request->project_id)->value('name');
        $lines = self::linesOf([$request->id], withInvoice: true)[$request->id] ?? [];
        $proving = $request->kind === RequestKind::Advance && $request->status === RequestStatus::Released;
        $rejected = $request->status === RequestStatus::InReview && array_any($lines, fn (array $line): bool => $line['status'] === LineStatus::Rejected->value);

        return [
            'request' => [
                'id' => $request->id,
                'kind' => $request->kind->value,
                'kindLabel' => $request->kind->label(),
                'status' => $request->status->value,
                'statusLabel' => $request->statusLabel(),
                'reason' => $request->reason,
                'project' => is_string($project) ? $project : null,
                'startsOn' => $request->starts_on->toDateString(),
                'endsOn' => $request->ends_on->toDateString(),
                'amount' => Mxn::plain($request->amount_cents),
                'approver' => $request->approver_employee_id === null ? null : $this->roster->find($request->approver_employee_id)?->name,
                'returned' => RequestPages::owed($request),
                // Of an advance given: how much, the day to prove it, and whether it went past that day unresolved.
                'released' => $request->released_cents === null ? null : Mxn::plain($request->released_cents),
                'proofDueOn' => $request->proof_due_on?->toDateString(),
                'overdue' => $request->isOverdue(),
            ],
            'lines' => $lines,
            'canAddProof' => $proving,
            'canSubmitProof' => $proving && array_any($lines, fn (array $line): bool => $line['phase'] === LinePhase::Actual->value),
            'canCancel' => $rejected || in_array($request->status, [RequestStatus::AwaitingManager, RequestStatus::AwaitingAccounting], true),
            'today' => CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString(),
            'categories' => $proving ? self::categories() : [],
        ];
    }

    /** Whether the person has a request not resolved yet: one to see through after their center switched Gastos off. */
    public static function hasOpen(string $employeeId): bool
    {
        return ExpenseRequest::query()->where('employee_id', $employeeId)->whereIn('status', RequestStatus::open())->exists();
    }

    /**
     * The categories in use, to pick one.
     *
     * @return list<array{id: string, name: string}>
     */
    private static function categories(): array
    {
        return array_values(ExpenseCategory::query()->whereNull('archived_at')->orderBy('name')->orderBy('id')->get(['id', 'name'])->map(fn (ExpenseCategory $category): array => ['id' => $category->id, 'name' => $category->name])->all());
    }

    /**
     * The lines of these requests, in two queries whatever their number, by request: estimated or spent, what accounting
     * said of it (and why it rejected it). A line says what proves it (a PDF, a photo), never where its files are, and, for
     * every reader, what the SAT said of its invoice and the invoice's total when the line claims only part of it
     * (criterio C-09); for the person, also what was read of the invoice (`withInvoice`).
     *
     * @param  list<string>  $requestIds
     * @return array<string, list<array{id: string, phase: string, status: string, rejectionReason: string|null, category: string, amount: string, accepted: string|null, exceedsPolicy: bool, spentOn: string|null, description: string|null, receipts: list<string>, deductible: bool, sat: string|null, invoiceTotal: string|null, invoice?: array{issuer: string|null, rfc: string, uuid: string, total: string}|null}>>
     */
    public static function linesOf(array $requestIds, bool $withInvoice = false): array
    {
        $lines = ExpenseLine::query()->whereIn('request_id', $requestIds)->orderBy('created_at')->orderBy('id')->get();
        $categories = ExpenseCategory::query()->whereKey($lines->pluck('category_id')->unique()->values())->get(['id', 'name'])->mapWithKeys(fn (ExpenseCategory $category): array => [$category->id => $category->name]);
        $rows = [];

        foreach ($lines as $line) {
            $rows[$line->request_id][] = [
                'id' => $line->id,
                'phase' => $line->phase->value,
                'status' => $line->status->value,
                'rejectionReason' => $line->rejection_reason,
                'category' => $categories->get($line->category_id, ''),
                'amount' => Mxn::plain($line->amount_cents),
                // Accepted up to its cap: what was recognized of it, the rest the person's.
                'accepted' => $line->accepted_cents === null ? null : Mxn::plain($line->accepted_cents),
                'exceedsPolicy' => $line->exceeds_policy,
                'spentOn' => $line->spent_on?->toDateString(),
                'description' => $line->description,
                'receipts' => array_values(array_filter([$line->xml_path === null ? null : 'xml', $line->pdf_path === null ? null : 'pdf', $line->photo_path === null ? null : 'photo'])),
                'deductible' => $line->deductible,
                'sat' => $line->sat_status?->value,
                'invoiceTotal' => $line->cfdi_total_cents !== null && $line->amount_cents < $line->cfdi_total_cents ? Mxn::plain($line->cfdi_total_cents) : null,
                ...($withInvoice ? ['invoice' => self::invoiceOf($line)] : []),
            ];
        }

        return $rows;
    }

    /**
     * What was read of the invoice of a line, for the person: who issued it, its RFC, its folio fiscal and its total.
     *
     * @return array{issuer: string|null, rfc: string, uuid: string, total: string}|null
     */
    private static function invoiceOf(ExpenseLine $line): ?array
    {
        if ($line->cfdi_uuid === null || $line->issuer_rfc === null || $line->cfdi_total_cents === null) {
            return null;
        }

        return ['issuer' => $line->issuer_name, 'rfc' => $line->issuer_rfc, 'uuid' => mb_strtoupper($line->cfdi_uuid), 'total' => Mxn::plain($line->cfdi_total_cents)];
    }
}
