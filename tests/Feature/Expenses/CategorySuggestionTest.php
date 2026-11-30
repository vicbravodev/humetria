<?php

declare(strict_types=1);

use App\Modules\Expenses\Data\CfdiFacts;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Support\CategorySuggestion;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;

mutates(CategorySuggestion::class);

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create());
    $this->hotel = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Hospedaje', 'sat_prefixes' => ['9011']]);
    $this->meals = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Alimentos', 'sat_prefixes' => ['9010']]);
});

/** @param  list<array{0: string, 1: int}>  $concepts  key and amount in millionths of a peso, in the order of the invoice */
function suggestionFor(array $concepts): ?string
{
    $concepts = array_map(fn (array $concept): array => ['key' => $concept[0], 'amount' => $concept[1]], $concepts);

    return CategorySuggestion::for(new CfdiFacts('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B', 'AAA010101AAA', 'XAXX010101000', 1_00, CarbonImmutable::parse('2026-11-20'), $concepts));
}

it('suggests the category of the concept of the largest amount, not the first by name', function (): void {
    expect(suggestionFor([['90111800', 7_968_280_000], ['90101501', 1_000_000_000]]))->toBe($this->hotel->id)
        ->and(suggestionFor([['90111800', 500_000_000], ['90101501', 1_000_000_000]]))->toBe($this->meals->id);
});

it('suggests the first concept in the invoice between two of the same amount', function (): void {
    expect(suggestionFor([['90111800', 1_000_000_000], ['90101501', 1_000_000_000]]))->toBe($this->hotel->id)
        ->and(suggestionFor([['90101501', 1_000_000_000], ['90111800', 1_000_000_000]]))->toBe($this->meals->id);
});

it('passes over the largest concept when no category knows its key', function (): void {
    expect(suggestionFor([['43211500', 9_000_000_000], ['90101501', 1_000_000_000]]))->toBe($this->meals->id)
        ->and(suggestionFor([['43211500', 9_000_000_000]]))->toBeNull();
});

it('takes the longest prefix for a concept, and never an archived category', function (): void {
    $lodging = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Hotel de viaje', 'sat_prefixes' => ['901118']]);
    ExpenseCategory::factory()->archived()->create(['tenant_id' => $this->tenant->id, 'sat_prefixes' => ['90111800']]);

    expect(suggestionFor([['90111800', 1_000_000]]))->toBe($lodging->id);
});

it('takes the first by name between two prefixes of the same length for a concept', function (): void {
    $other = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Viajes', 'sat_prefixes' => ['9011']]);

    expect(suggestionFor([['90111800', 1_000_000]]))->toBe($this->hotel->id)
        ->and($other->name)->toBe('Viajes');
});

// A Google Ads invoice (84111506) knows no category: it goes to the one in use that takes what no other does (Otros).
it('suggests the one category in use without prefixes when no category knows any key of the invoice', function (): void {
    $others = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Otros', 'sat_prefixes' => []]);

    expect(suggestionFor([['84111506', 1_724_140_000]]))->toBe($others->id)
        // A key some category knows still wins over the catch-all.
        ->and(suggestionFor([['84111506', 9_000_000_000], ['90101501', 1_000_000]]))->toBe($this->meals->id);
});

it('suggests nothing when no key is known and the catch-all is not one category in use', function (): void {
    ExpenseCategory::factory()->archived()->create(['tenant_id' => $this->tenant->id, 'name' => 'Otros', 'sat_prefixes' => []]);

    expect(suggestionFor([['84111506', 1_000_000]]))->toBeNull();

    ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Otros', 'sat_prefixes' => []]);
    ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Varios', 'sat_prefixes' => []]);

    expect(suggestionFor([['84111506', 1_000_000]]))->toBeNull();
});
