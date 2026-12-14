<?php

declare(strict_types=1);

use App\Modules\Expenses\Data\LineFacts;
use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Support\LineTerms;
use App\Modules\Expenses\Support\PolicyTerms;

mutates(LineTerms::class);

// Whether an expense goes past the policy, and whether the person must say why (C-17, plan «Por enviar» §3): one rule for an
// expense kept to ask for later and for a line, at keeping it and at sending it. `$restCents` is what goes before it without
// invoice in its request, in the order spent_on, created_at, id.

/** A hotel of `$cents`: with a photo unless said, without invoice unless said, the person's money unless said. */
function hotelFacts(int $cents, bool $hasReceipt = true, bool $invoiced = false, PaidWith $paidWith = PaidWith::Own): LineFacts
{
    return new LineFacts('hotel', $cents, $hasReceipt, $invoiced, $paidWith);
}

it('marks what goes past the cap of its category, and asks why of it', function (int $cents, bool $past): void {
    expect(LineTerms::flags(new PolicyTerms(['hotel' => 1_500_00]), hotelFacts($cents, invoiced: true), 0))->toBe(['exceeds' => $past, 'needsWhy' => $past]);
})->with([
    'at the cap' => [1_500_00, false],
    'a cent above' => [1_500_01, true],
]);

it('marks a ticket past the cap without invoice of one receipt, or of its request with what goes before it', function (int $cents, int $rest, bool $past): void {
    expect(LineTerms::flags(new PolicyTerms(noInvoiceCap: 500_00, noInvoiceRequestCap: 800_00), hotelFacts($cents), $rest))->toBe(['exceeds' => $past, 'needsWhy' => $past]);
})->with([
    'at the cap of one' => [500_00, 0, false],
    'a cent past the cap of one' => [500_01, 0, true],
    'reaching the cap of the request' => [300_00, 500_00, false],
    'a cent past the cap of the request' => [300_01, 500_00, true],
]);

it('never holds an invoice to the caps without invoice', function (): void {
    expect(LineTerms::flags(new PolicyTerms(noInvoiceCap: 100_00, noInvoiceRequestCap: 100_00), hotelFacts(900_00, invoiced: true), 900_00))->toBe(['exceeds' => false, 'needsWhy' => false]);
});

it('never holds what the company wallet paid to the caps without invoice, but still to its category\'s (C-27)', function (): void {
    $terms = new PolicyTerms(['hotel' => 1_000_00], noInvoiceCap: 100_00);

    expect(LineTerms::flags($terms, hotelFacts(900_00, paidWith: PaidWith::CompanyWallet), 0))->toBe(['exceeds' => false, 'needsWhy' => false])
        ->and(LineTerms::flags($terms, hotelFacts(1_000_01, paidWith: PaidWith::CompanyWallet), 0))->toBe(['exceeds' => true, 'needsWhy' => true])
        ->and(LineTerms::flags($terms, hotelFacts(900_00, paidWith: PaidWith::CompanyCard), 0))->toBe(['exceeds' => true, 'needsWhy' => true]);
});

it('holds what still waits for its receipt only to its category, and asks no why of it until it has one (P14)', function (): void {
    $terms = new PolicyTerms(['hotel' => 1_000_00], noInvoiceCap: 100_00, noInvoiceRequestCap: 100_00);

    expect(LineTerms::flags($terms, hotelFacts(900_00, hasReceipt: false), 900_00))->toBe(['exceeds' => false, 'needsWhy' => false])
        ->and(LineTerms::flags($terms, hotelFacts(1_000_01, hasReceipt: false), 0))->toBe(['exceeds' => true, 'needsWhy' => false]);
});

it('marks nothing without a policy', function (): void {
    expect(LineTerms::flags(new PolicyTerms, hotelFacts(99_999_99), 99_999_99))->toBe(['exceeds' => false, 'needsWhy' => false]);
});

it('counts what goes without invoice: a ticket paid by the person or the card, never an invoice, what waits for its receipt or the wallet', function (): void {
    expect(LineTerms::counted(hotelFacts(300_00)))->toBe(300_00)
        ->and(LineTerms::counted(hotelFacts(300_00, paidWith: PaidWith::CompanyCard)))->toBe(300_00)
        ->and(LineTerms::counted(hotelFacts(300_00, invoiced: true)))->toBe(0)
        ->and(LineTerms::counted(hotelFacts(300_00, hasReceipt: false)))->toBe(0)
        ->and(LineTerms::counted(hotelFacts(300_00, paidWith: PaidWith::CompanyWallet)))->toBe(0);
});
