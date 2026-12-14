<?php

declare(strict_types=1);

namespace Database\Factories\Expenses;

use App\Modules\Expenses\Models\ExpenseDraft;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A taxi of $350 a person of its own company spent on Tuesday 10 November and keeps to ask for later, still without its
 * receipt, in a category of the company, touched by the person now.
 *
 * @extends Factory<ExpenseDraft>
 */
final class ExpenseDraftFactory extends Factory
{
    protected $model = ExpenseDraft::class;

    /**
     * @return array<model-property<ExpenseDraft>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'employee_id' => fn (array $attributes) => EmployeeFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'category_id' => fn (array $attributes) => ExpenseCategoryFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'amount_cents' => 350_00,
            'spent_on' => '2026-11-10',
            'touched_at' => now(),
        ];
    }

    /** With the stamped CFDI of `$uuid` of $10,403.20, deductible. */
    public function invoiced(string $uuid): self
    {
        return $this->state([
            'cfdi_uuid' => $uuid,
            'issuer_rfc' => 'AAA010101AAA',
            'receiver_rfc' => 'XAXX010101000',
            'cfdi_total_cents' => 10_403_20,
            'xml_path' => 'receipts/invoice.xml',
            'deductible' => true,
        ]);
    }

    /** With the photo of a ticket without invoice, of the SHA-256 `$fingerprint` as it came. */
    public function ticket(string $fingerprint): self
    {
        return $this->state(['receipt_sha256' => $fingerprint, 'photo_path' => 'receipts/ticket.jpg']);
    }
}
