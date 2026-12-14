<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Expenses\ExpenseSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * What a company sets once for Gastos (diseño §5.5): how many managers approve, the amount above which one more does, the
 * business days before the next manager steps in, the business days to prove an advance, whether an open advance
 * blocks asking for another, whether accounting is told of the caps of the LISR (C-25) and the business days accounting has to undo
 * one of its decisions (C-29; null, no limit). One per company; until it saves them, the defaults hold.
 *
 * @property string $id
 * @property string $tenant_id
 * @property int $approval_levels
 * @property int|null $threshold_cents
 * @property int $escalation_business_days
 * @property int $proof_business_days
 * @property bool $block_open_advances
 * @property bool $isr_cap_warnings
 * @property int|null $undo_days
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'approval_levels', 'threshold_cents', 'escalation_business_days', 'proof_business_days', 'block_open_advances', 'isr_cap_warnings', 'undo_days'])]
#[UseFactory(ExpenseSettingFactory::class)]
final class ExpenseSetting extends Model
{
    /** @use HasFactory<ExpenseSettingFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /** The defaults of the table, so a company that never saved its settings reads the same values. */
    protected $attributes = [
        'approval_levels' => 1,
        'threshold_cents' => null,
        'escalation_business_days' => 3,
        'proof_business_days' => 10,
        'block_open_advances' => false,
        'isr_cap_warnings' => true,
        'undo_days' => null,
    ];

    /** The settings of the current company, or its defaults (not saved) when it never saved them. */
    public static function forCurrent(): self
    {
        return self::query()->first() ?? new self;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'approval_levels' => 'integer',
            'threshold_cents' => 'integer',
            'escalation_business_days' => 'integer',
            'proof_business_days' => 'integer',
            'block_open_advances' => 'boolean',
            'isr_cap_warnings' => 'boolean',
            'undo_days' => 'integer',
        ];
    }
}
