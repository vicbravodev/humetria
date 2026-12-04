<?php

declare(strict_types=1);

use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Jobs\VerifyCfdi;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Models\Employee;
use App\Support\DemoMail;
use Database\Seeders\Demo\DemoRoster;
use Database\Seeders\Demo\Stories\OrganizationStory;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

/*
 * The expenses story's groups: DemoStoriesTest includes this file inside its one test, on the prepared demo (prepared with
 * the SAT switched on, as in production), so `$this` is that test.
 */
return [
    'tells expenses with requests in each tab' => function (): void {
        $requests = ExpenseRequest::query()->get();
        $of = fn (RequestKind $kind, RequestStatus $status): int => $requests->where('kind', $kind)->where('status', $status)->count();

        // Every center has it, under one policy for the whole company.
        expect(ExpenseCenter::query()->count())->toBe(count(DemoRoster::CENTERS))
            ->and(ExpensePolicy::query()->count())->toBeGreaterThan(0);

        // Something in every tab: with a manager, to release, given and not proven yet, in review, to pay, and closed.
        expect($requests->where('status', RequestStatus::AwaitingManager)->count())->toBeGreaterThan(0)
            ->and($of(RequestKind::Advance, RequestStatus::AwaitingAccounting))->toBeGreaterThan(0)
            ->and($of(RequestKind::Advance, RequestStatus::Released))->toBeGreaterThan(0)
            ->and($requests->where('status', RequestStatus::InReview)->count())->toBeGreaterThan(0)
            ->and($of(RequestKind::Reimbursement, RequestStatus::Approved))->toBeGreaterThan(0)
            ->and($of(RequestKind::Reimbursement, RequestStatus::Settled))->toBeGreaterThan(0)
            ->and($of(RequestKind::Advance, RequestStatus::Settled))->toBeGreaterThan(0);

        // Varied: several people, categories and amounts, every one of them a fictitious person of the roster.
        $lines = ExpenseLine::query()->get();

        expect($requests->pluck('employee_id')->unique()->count())->toBeGreaterThanOrEqual(6)
            ->and($lines->pluck('category_id')->unique()->count())->toBeGreaterThanOrEqual(5)
            ->and($requests->pluck('amount_cents')->unique()->count())->toBe($requests->count());

        foreach (Employee::query()->whereKey($requests->pluck('employee_id'))->get() as $person) {
            expect($person->email)->toEndWith('@'.DemoMail::DOMAIN);
        }

        // What was spent came with its receipt: invoices to the company (the RFC of each person's center), and tickets.
        $actual = $lines->where('phase', LinePhase::Actual);
        $invoiced = $actual->whereNotNull('cfdi_uuid');
        $disk = Storage::disk(config()->string('filesystems.expense_files'));

        expect($invoiced->count())->toBeGreaterThanOrEqual(5)
            ->and($actual->whereNull('cfdi_uuid')->count())->toBeGreaterThan(0)
            ->and($invoiced->pluck('receiver_rfc')->unique()->all())->toBe([OrganizationStory::RFC])
            ->and($invoiced->pluck('cfdi_uuid')->unique()->count())->toBe($invoiced->count());

        foreach ($actual as $line) {
            expect($disk->exists($line->xml_path ?? $line->photo_path ?? $line->pdf_path ?? ''))->toBeTrue();
        }
    },

    'never queues a SAT check while preparing the demo' => function (): void {
        Bus::assertNotDispatched(VerifyCfdi::class);

        // Switched off only while the story ran: the company's switch is as it was.
        expect(config('expenses.sat_enabled'))->toBeTrue();
    },

    'leaves every invoice not consulted' => function (): void {
        $invoiced = ExpenseLine::query()->whereNotNull('cfdi_uuid')->get();

        expect($invoiced)->not->toBeEmpty()
            ->and($invoiced->pluck('sat_status')->unique()->all())->toBe([null]);
    },
];
