<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * Gastos: anticipos y reembolsos. Its panel routes live in routes/expenses.php, required from the company group in
 * routes/company.php. Contracts and listeners are bound here as they appear.
 */
final class ExpensesServiceProvider extends ServiceProvider {}
